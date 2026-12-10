## Design Note — Multi-Warehouse Stock Caching Layer

### 1. Cache Key Scheme
Data yang di-cache adalah hasil paginasi JSON dari endpoint daftar produk beserta stok per gudang (`GET /api/products`). Setiap key dibentuk secara deterministik menggunakan pola:

```text
stock:list:{sha1_hash}
```

Sebelum di-hash dengan `sha1`, payload dinormalisasi terlebih dahulu agar parameter dengan urutan berbeda tetap menghasilkan key yang sama:
* **`scope_versions`**: Daftar `warehouse_id` aktif milik user (dari tabel pivot `user_warehouse`) yang diurutkan menaik, dipasangkan dengan nomor versi masing-masing gudang (`stock:ver:{warehouse_id}`).
* **`filters`**: Kriteria penyaringan aktif (`category_id`, `warehouse_id`, `search`) setelah nilai kosong dibuang, tipe data di-cast, dan urutan key disortir (`ksort`).
* **`page` & `per_page`**: Nomor halaman dan ukuran halaman (dibatasi maksimal `max_per_page` di config untuk mencegah pembuatan key liar).

**Alasan desain:**
* **Isolasi antar gudang:** Karena `scope_versions` diambil dari hak akses user di server (bukan input URL), dua user dengan akses gudang berbeda tidak akan pernah menghasilkan hash yang sama. Jika user memfilter `warehouse_id` di luar hak aksesnya, request langsung ditolak (`403 Forbidden`).
* **Keamanan & efisiensi key:** `sha1` menjaga panjang key tetap 40 karakter dan bebas dari karakter khusus yang berisiko bermasalah pada driver `file` atau `database`.

---

### 2. TTL Choice & Konsekuensi Data Stale
* **Konfigurasi:** TTL diatur melalui `STOCK_CACHE_TTL` di `.env` dan dibaca lewat `config('stock.cache_ttl')` dengan nilai default **120 detik** (2 menit), tanpa angka *hardcoded* di kode aplikasi.
* **Alasan pemilihan angka 120 detik:** Invalidasi utama saat perubahan stok sudah ditangani secara aktif melalui *versioned key*. Rentang 2 menit cukup untuk menyerap trafik baca yang berulang pada halaman daftar produk, sekaligus menjaga memori cache tidak menumpuk oleh key versi lama (*orphaned keys*) dan membatasi usia data lama apabila proses invalidasi gagal saat cache store bermasalah.
* **Konsekuensi data *stale*:** Jika terjadi keterlambatan invalidasi atau user lain masih melihat cache lokal Pinia di browser sebelum TTL frontend habis, angka stok yang tampil di layar daftar produk bisa tertinggal sementara. Namun, hal ini tidak merusak integritas data karena seluruh transaksi mutasi stok membaca langsung ke database dengan *row-level lock*.

---

### 3. Invalidation Strategy (Versioned Key)
Setiap gudang memiliki penanda versi bilangan bulat di cache dengan format `stock:ver:{warehouse_id}` (dimulai dari `1`).
* Setiap kali transaksi movement (`in`, `out`, `transfer`, `adjust`) berhasil di-commit ke database, versi gudang yang terdampak dinaikkan secara atomik (`Cache::increment`) di dalam `DB::afterCommit()`. Untuk `transfer`, versi dinaikkan pada gudang asal maupun gudang tujuan.
* Key versi **tidak diberi TTL pendek** agar nomor versi tidak ter-reset kembali ke `1` saat key daftar produk lama masih tersimpan di cache.

**Kenapa *versioned key* dipilih dibanding `Cache::tags()` atau `Cache::forget()`:**
1. **Kompatibel di semua driver:** `Cache::tags()` hanya berjalan di Redis/Memcached dan gagal pada driver `file` atau `database`, sedangkan *versioned key* bekerja di semua driver Laravel.
2. **Tanpa pelacakan kombinasi key:** Satu gudang bisa memiliki puluhan kombinasi filter, `page`, dan `per_page`. Menaikkan satu angka versi otomatis mengabaikan seluruh key lama sekaligus.
3. **Aman dari *race condition*:** Jika ada request baca yang lambat selesai bersamaan dengan transaksi update stok, hasil baca lama tersimpan di versi sebelumnya (`v1`) sehingga tidak mencemari versi terbaru (`v2`).

---

### 4. What is Not Cached and Why
* **Pengecekan stok saat transaksi mutasi (`out`, `transfer`, `adjust`):** Wajib membaca langsung dari database menggunakan `lockForUpdate()` di dalam `DB::transaction` agar dua request bersamaan tidak pernah membuat stok menjadi negatif.
* **Riwayat pergerakan stok (`StockMovement` untuk Auditor):** Bersifat *append-only* dan digunakan untuk kebutuhan audit sehingga membutuhkan akurasi *real-time* 100% dengan frekuensi akses yang lebih rendah dibanding halaman stok utama.
* **Daftar produk di bawah `reorder_level` (Purchasing):** Perlu langsung mencerminkan stok terbaru setelah barang keluar agar keputusan *restock* tidak tertunda.

---

### 5. Keputusan Teknis Tambahan
* **Fallback saat cache gagal:** Operasi baca/tulis cache dibungkus `try/catch`. Jika Redis/cache store error, sistem mencatat log (`Log::error`), mengambil data langsung dari database, dan tetap mengembalikan status `200` dengan header `X-Cache: MISS`.
* **Gudang nonaktif (`is_active = false`):** Tidak disertakan dalam `activeWarehouseIds()` sehingga user tidak dapat melihat maupun melakukan mutasi stok pada gudang yang sudah dinonaktifkan.
* **Pencatatan `transfer` dan `adjust`:** `transfer` dicatat sebagai sepasang baris *append-only* (`-qty` di gudang asal dan `+qty` di gudang tujuan) dengan urutan penguncian `warehouse_id` menaik untuk mencegah *deadlock*. `adjust` menggunakan selisih (`+/-`) dengan kolom `note` wajib diisi.

---

### 6. Review AI-Generated Snippet (Day 1)

Snippet yang direview:
```php
$key = 'stock:' . $request->category . ':' . $request->page;
return Cache::remember($key, 600, fn () => $this->query($request)->paginate(20));
```

**4 Temuan Masalah & Dampaknya:**
1. **Tidak ada *warehouse scope* pada key:** Key hanya memuat `category` dan `page`. User dari gudang berbeda yang membuka kategori dan halaman yang sama akan menerima data cache milik user lain (**kebocoran data antar gudang**).
2. **Tidak ada `per_page` pada key (serta hardcoded `paginate(20)`):** Permintaan dengan ukuran halaman berbeda akan berbagi key yang sama atau dipaksa menjadi 20 item per halaman.
3. **Tidak ada mekanisme invalidasi saat movement:** Tidak ada versi gudang maupun *cache busting* ketika stok berubah, sehingga angka stok tetap basi (*stale*) hingga 10 menit meskipun sudah ada barang masuk atau keluar.
4. **TTL *hardcoded* (`600`):** Durasi cache ditulis langsung di dalam kode sehingga tidak dapat disesuaikan lewat konfigurasi lingkungan (`.env` / `config`).

**Usulan Perbaikan:**
Gunakan `StockCacheService` yang menyertakan `activeWarehouseIds()` beserta versi gudang ke dalam payload key yang dinormalisasi dan di-hash, mengambil nilai TTL dari `config('stock.cache_ttl')`, membungkus akses cache dengan fallback ke database, serta menambahkan header `X-Cache: HIT / MISS` pada response.

---

### 7. Lingkungan & Apa yang Akan Dikerjakan Selanjutnya
* **Lingkungan terverifikasi:** Laravel Framework `13.46.0`, `cache.default = redis`, `database.default = pgsql`.
* **Langkah berikutnya (post-MVP):**
  1. **Metrik cache hit rate & observability:** Catat rasio `HIT` vs `MISS` dan frekuensi fallback error ke metrik/monitoring agar efektivitas TTL 120 detik bisa dievaluasi berbasis data.
  2. **Cache warming:** Pre-warm halaman pertama daftar produk untuk kombinasi gudang yang paling sering diakses setelah transaksi *movement* besar.
  3. **Rate limiting:** Terapkan `throttle` pada endpoint `GET /api/products` dan endpoint mutasi untuk mencegah penyalahgunaan kombinasi filter maupun *burst* request.
  4. **Event-based invalidation (opsional):** Pindahkan pemanggilan `bumpVersions` ke domain event/listener (`StockMoved`) bila modul lain ikut memicu perubahan stok di luar `StockMovementService`.