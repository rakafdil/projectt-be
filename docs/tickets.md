# Tiket Backend: projectt-be (Laravel)

Tes: Multi-Warehouse Inventory, caching layer pada daftar produk + stok.
Deadline: **Jumat**. Pass mark: 70/100.

**Aturan yang tidak boleh dilanggar**
- Data tidak boleh bocor antar gudang (otomatis gagal).
- Stok tidak boleh negatif, termasuk saat request bersamaan.
- Setiap baris kode harus bisa dijelaskan tanpa AI (walkthrough).
- Catat pemakaian AI di `AI-LOG.md` (tool, prompt, output). Jangan pakai data asli, hanya fixture seed.

**Cara memakai daftar ini**
- Satu tiket = satu atau beberapa commit kecil. Tulis pesan commit yang jelas, misalnya `feat: add warehouse-scoped cache key`.
- Centang `[ ]` setelah acceptance criteria benar-benar terpenuhi dan sudah kamu jalankan sendiri.
- Kolom "Cara jelaskan" adalah pertanyaan latihan untuk walkthrough.

---

## Ringkasan

| ID | Judul | Prioritas | Hari |
|---|---|---|---|
| BE-00 | Setup repo dan cek cache driver | Wajib | Rabu |
| BE-01 | Design note dan review snippet | Wajib | Rabu |
| BE-02 | TTL dari config/env | Wajib | Rabu |
| BE-03 | Akses gudang (scope user) | Wajib | Rabu |
| BE-04 | Versi cache per gudang | Wajib | Kamis |
| BE-05 | Cache key builder | Wajib | Kamis |
| BE-06 | Endpoint daftar produk + cache + header | Wajib | Kamis |
| BE-07 | Fallback saat cache gagal | Wajib | Kamis |
| BE-08 | Movement `in` | Wajib | Kamis |
| BE-09 | Movement `out` + guard stok | Wajib | Kamis |
| BE-10 | Movement `transfer` | Wajib | Kamis |
| BE-11 | Movement `adjust` | Wajib | Kamis |
| BE-12 | Invalidasi cache di setiap movement | Wajib | Kamis |
| BE-13 | Riwayat movement (auditor) | Wajib | Kamis |
| BE-14 | Daftar stok di bawah reorder level (purchasing) | Wajib | Kamis |
| BE-15 | Tes otomatis | Wajib | Jumat pagi |
| BE-16 | Verifikasi manual, PR final, AI log | Wajib | Jumat |

Urutan di atas disusun supaya pondasi (config, scope, versi, key) selesai sebelum endpoint dan movement.

---

## BE-00: Setup repo dan cek cache driver

**Tujuan:** tahu persis lingkungan yang dipakai sebelum mendesain.

**Langkah**
- Clone `projectt-be`, salin `.env.example` ke `.env` bila belum ada, jalankan migrasi dan seeder.
- Cek driver: lihat `CACHE_STORE` (Laravel 11+) atau `CACHE_DRIVER` (lama) di `.env`, atau `config('cache.default')` di `php artisan tinker`.
- Cek juga `config/cache.php` dan apakah Redis tersedia di lingkungan lokal.

**Acceptance criteria**
- [x] Repo jalan lokal, test bawaan (kalau ada) lulus.
- [x] Driver tercatat (file / database / redis / lainnya) beserta versi Laravel. *(Tercatat: Laravel Framework 13.46.0, `cache.default = redis`, `database.default = pgsql`.)*
- [x] Ada seeder dengan minimal: 2 gudang, 3 user dengan scope berbeda, beberapa kategori dan produk, beberapa baris stok.

**Cara jelaskan:** apa itu cache driver, dan kenapa hasilnya mempengaruhi pilihan tag vs versioned key?

---

## BE-01: Design note dan review snippet

**Tujuan:** deliverable Hari 1, ditulis **dengan kata-katamu sendiri** di deskripsi PR.

**Isi yang harus ada**
- Skema cache key (apa saja yang masuk, dan alasannya).
- Pilihan TTL dan alasannya, plus konsekuensi data stale.
- Strategi invalidasi (versioned key atau tag, dan kenapa).
- Apa yang **tidak** di-cache dan kenapa (misalnya riwayat movement, data yang harus selalu segar).
- Review snippet: 4 temuan (tanpa warehouse scope di key, tanpa `per_page`, tanpa invalidasi, TTL hardcoded) masing-masing dengan usulan perbaikan.

**Acceptance criteria**
- [x] Design note ada di deskripsi PR.
- [x] Keempat temuan snippet tertulis dengan penjelasan dampaknya.
- [ ] Kamu bisa menjelaskan design note dari ingatan tanpa melihat tulisan.

---

## BE-02: TTL dari config/env

**Tujuan:** TTL tidak ditulis langsung di kode.

**Langkah**
- Tambah variabel env (misalnya `STOCK_CACHE_TTL`) dan entri di config (misalnya `config/stock.php` atau `config/cache.php`) dengan default yang masuk akal.
- Tambahkan ke `.env.example`.

**Acceptance criteria**
- [x] Tidak ada angka TTL hardcoded di controller/service.
- [x] Mengubah env mengubah TTL tanpa mengubah kode.
- [x] Alasan nilai default ditulis di design note.

**Cara jelaskan:** kenapa angka TTL itu? Apa yang terjadi kalau terlalu panjang atau terlalu pendek?

---

## BE-03: Akses gudang (scope user)

**Tujuan:** setiap query dan aksi dibatasi ke gudang yang ditugaskan ke user (story 7). Ini inti pencegahan kebocoran data.

**Langkah**
- Buat satu tempat tunggal untuk mendapatkan daftar `warehouse_id` milik user (relasi `UserWarehouse`).
- Terapkan di query daftar produk, riwayat movement, daftar stok rendah, dan semua aksi movement.
- Tangani role: `staff`, `manager`, `purchasing`, `auditor` (siapa boleh apa, lihat user stories 1-7).
- Gudang `is_active = false`: putuskan perilakunya dan catat di design note.

**Acceptance criteria**
- [x] User hanya melihat dan mengubah stok di gudang yang ditugaskan.
- [x] Filter `warehouse` ke gudang di luar scope menghasilkan 403 atau hasil kosong (pilih satu, konsisten, dan tulis alasannya).
- [x] Auditor tidak bisa membuat movement (403).
- [x] Staff tidak bisa melakukan transfer bila role tidak mengizinkan (sesuai user story).

**Cara jelaskan:** di mana tepatnya scope diterapkan, dan bagaimana kamu memastikan tidak ada jalur yang terlewat?

---

## BE-04: Versi cache per gudang

**Tujuan:** mekanisme invalidasi yang bekerja di semua driver.

**Langkah**
- Simpan nomor versi per gudang (misalnya key `stock:ver:{warehouse_id}`, mulai dari 1).
- Buat helper: `getVersion(warehouseId)` dan `bumpVersion(warehouseId)`.
- Pastikan `bumpVersion` atomik (increment, bukan baca lalu tulis).
- Jangan beri TTL pendek pada key versi (kalau versi hilang lalu kembali ke 1, key lama bisa hidup lagi; pikirkan dan tulis keputusanmu).

**Acceptance criteria**
- [x] Versi awal dan naik berurutan.
- [x] Bump untuk gudang A tidak mempengaruhi key milik gudang B.
- [x] Helper aman dipanggil saat cache store gagal (lihat BE-07).

**Cara jelaskan:** kenapa versi dinaikkan, bukan menghapus key satu per satu?

---

## BE-05: Cache key builder

**Tujuan:** satu fungsi yang membentuk key, dipakai di semua tempat.

**Key harus memuat**
- filter (kategori, gudang, dan filter lain),
- `page`,
- `per_page`,
- scope gudang user **beserta versi masing-masing gudang**.

**Langkah**
- Normalisasi input: urutkan daftar gudang, buang nilai kosong, cast tipe, supaya request yang sama menghasilkan key yang sama.
- Hash bagian panjang (misalnya `md5`/`sha1` dari payload ter-normalisasi) supaya panjang key aman.
- Beri prefix yang jelas, misalnya `stock:list:`.

**Acceptance criteria**
- [x] Dua user dengan scope berbeda selalu menghasilkan key berbeda untuk filter yang sama.
- [x] `per_page` berbeda menghasilkan key berbeda.
- [x] Urutan parameter atau urutan gudang yang berbeda menghasilkan key yang sama.
- [x] Versi gudang yang naik mengubah key.

**Cara jelaskan:** apa yang terjadi kalau user dipindah ke gudang lain? Bagaimana key menjaga data tidak bocor?

---

## BE-06: Endpoint daftar produk + cache + header

**Tujuan:** read path yang di-cache (story 5).

**Langkah**
- Endpoint daftar produk dengan stok per gudang, filter kategori dan gudang, `page`, `per_page`.
- Gunakan `Cache::remember` (atau setara) dengan key dari BE-05 dan TTL dari BE-02.
- Validasi `per_page` (batas maksimum) supaya key tidak bisa dibanjiri nilai liar.
- Tambah header `X-Cache: HIT` atau `MISS` pada response.

**Acceptance criteria**
- [x] Request pertama `MISS`, request identik berikutnya `HIT`.
- [x] Hanya gudang dalam scope user yang muncul di data stok.
- [x] Response sama persis antara HIT dan MISS.
- [x] Header ada di semua response sukses endpoint ini.

**Cara jelaskan:** apa yang di-cache dan apa yang tidak? Kenapa?

---

## BE-07: Fallback saat cache gagal

**Tujuan:** outage cache tidak boleh menyebabkan 500.

**Langkah**
- Bungkus operasi baca/tulis cache dengan try/catch; saat gagal, query langsung ke database.
- Catat error ke log (jangan diam-diam menelan error).
- Header saat fallback: tentukan (misalnya `MISS`) dan tulis keputusanmu.
- Pastikan `getVersion`/`bumpVersion` dan proses movement juga tidak gagal total kalau cache mati.

**Acceptance criteria**
- [x] Dengan cache store dirusak (mock exception atau host salah), endpoint tetap 200 dengan data dari DB.
- [x] Movement tetap berhasil saat cache mati.
- [x] Error tercatat di log.

**Cara jelaskan:** apa yang terjadi kalau Redis mati di tengah request? Apa risikonya kalau bump versi gagal?

---

## BE-08: Movement `in`

**Tujuan:** barang masuk menambah stok (story 1).

**Langkah**
- Endpoint membuat `StockMovement` tipe `in` dan menambah `Stock` dalam satu transaksi DB.
- Buat baris `Stock` bila belum ada untuk kombinasi produk + gudang.
- Validasi: kuantitas positif, produk dan gudang valid, user punya akses ke gudang.

**Acceptance criteria**
- [x] Stok bertambah sesuai kuantitas.
- [x] Movement tercatat dengan `created_by` yang benar.
- [x] Gudang di luar scope ditolak.

---

## BE-09: Movement `out` + guard stok

**Tujuan:** barang keluar, menolak jumlah melebihi stok, aman saat concurrent (story 2).

**Langkah**
- Dalam `DB::transaction`, kunci baris stok (`lockForUpdate()`) **atau** pakai update atomik bersyarat (`WHERE quantity >= ?`), lalu cek hasilnya.
- Jika stok tidak cukup, tolak dengan respons yang jelas (misalnya 422) dan **jangan** buat movement.
- Pertimbangkan constraint di DB sebagai lapis pengaman tambahan (misalnya check `quantity >= 0` bila DB mendukung).

**Acceptance criteria**
- [x] Shipment lebih besar dari stok ditolak.
- [x] Dua request bersamaan yang total-nya melebihi stok: paling banyak satu yang lolos, stok akhir tidak negatif. *(Terverifikasi via `tests/Concurrency/ConcurrencyStockTest.php` di PostgreSQL.)*
- [x] Tidak ada movement yatim bila penolakan terjadi.

**Cara jelaskan:** kenapa cek-lalu-kurangi tanpa lock itu salah? Kenapa lock harus di dalam transaksi?

---

## BE-10: Movement `transfer`

**Tujuan:** pindah stok antar dua gudang dalam satu transaksi (story 3).

**Langkah**
- Validasi: gudang asal dan tujuan berbeda, user punya akses ke **keduanya**, kuantitas positif.
- Dalam satu transaksi: kurangi stok asal (dengan guard seperti BE-09), tambah stok tujuan, catat movement.
- Kunci dua baris stok dengan **urutan konsisten** (misalnya berdasarkan `warehouse_id` naik) untuk mencegah deadlock.
- Putuskan cara mencatat movement transfer (satu baris atau sepasang baris) dan tulis di design note.

**Acceptance criteria**
- [x] Kedua stok berubah bersamaan, atau tidak ada yang berubah (atomik).
- [x] Transfer melebihi stok asal ditolak.
- [x] Transfer ke gudang di luar scope ditolak.
- [x] Dua transfer saling berlawanan arah secara bersamaan tidak deadlock. *(Terverifikasi via `tests/Concurrency/ConcurrencyStockTest.php` di PostgreSQL.)*

**Cara jelaskan:** kenapa urutan lock penting?

---

## BE-11: Movement `adjust`

**Tujuan:** koreksi stok (tipe `adjust` ada di data model).

**Langkah**
- Tentukan semantik: apakah `quantity` adalah selisih (+/-) atau nilai akhir? Tulis keputusannya di design note.
- Guard yang sama: hasil akhir tidak boleh negatif.
- Batasi siapa yang boleh (misalnya manager), sesuai role.
- Catatan (`note`) wajib diisi untuk adjust.

**Acceptance criteria**
- [x] Stok sesuai semantik yang dipilih, tidak pernah negatif.
- [x] Movement tercatat append-only (tidak ada update/delete movement).

---

## BE-12: Invalidasi cache di setiap movement

**Tujuan:** angka stok tidak stale setelah movement (requirement 2).

**Langkah**
- Setelah movement `in`, `out`, `adjust`: bump versi gudang terkait. Setelah `transfer`: bump **kedua** gudang.
- Lakukan bump **setelah transaksi commit** (misalnya `DB::afterCommit`), bukan sebelum. Kalau sebelum, cache bisa terisi ulang dengan data lama.
- Jika transaksi gagal atau di-rollback, jangan bump.

**Acceptance criteria**
- [x] Setelah movement, request berikutnya ke daftar produk adalah `MISS` dan menunjukkan angka baru.
- [x] Transfer membuat cache kedua gudang tidak valid.
- [x] Rollback tidak mengubah versi.

**Cara jelaskan:** kenapa invalidasi setelah commit, bukan sebelum?

---

## BE-13: Riwayat movement (auditor)

**Tujuan:** auditor membaca riwayat per produk, tidak bisa mengubah stok (story 6).

**Langkah**
- Endpoint riwayat movement per produk, dibatasi ke gudang dalam scope user, urut terbaru, dipaginasi.
- Auditor hanya punya akses baca.
- Keputusan caching: biasanya **tidak** di-cache (data audit harus akurat); tulis alasannya di design note.

**Acceptance criteria**
- [x] Auditor bisa membaca riwayat, tapi semua endpoint tulis mengembalikan 403.
- [x] Movement dari gudang di luar scope tidak muncul.

---

## BE-14: Daftar stok di bawah reorder level (purchasing)

**Tujuan:** purchasing melihat produk di bawah `reorder_level` di gudang yang bisa ia akses (story 4).

**Langkah**
- Endpoint yang membandingkan `quantity` dengan `reorder_level` per produk per gudang, dibatasi scope user.
- Putuskan apakah di-cache; kalau iya, pakai skema key dan versi yang sama.

**Acceptance criteria**
- [x] Hanya produk di bawah reorder level yang muncul.
- [x] Hanya gudang dalam scope user yang dihitung.
- [x] Setelah movement, hasilnya mencerminkan stok terbaru.

---

## BE-15: Tes otomatis

**Tujuan:** bukti bahwa semuanya bekerja (bobot 10 poin).

**Tes minimal**
- [x] **Hit dan miss:** request pertama MISS, kedua HIT, header benar.
- [x] **Invalidasi:** setelah in/out/transfer/adjust, request berikutnya MISS dengan angka baru.
- [x] **Isolasi scope:** dua user dengan gudang berbeda tidak pernah melihat data satu sama lain, termasuk lewat cache.
- [x] **Per-page dan filter:** key berbeda menghasilkan hasil berbeda.
- [x] **Guard stok:** out dan transfer melebihi stok ditolak; stok tidak negatif.
- [x] **Concurrent shipment:** simulasikan dua shipment bersamaan (misalnya proses paralel atau tes khusus dengan DB yang mendukung locking); hasil akhir tidak negatif. *(Jalankan `vendor/bin/pest -c phpunit.concurrency.xml` pada PostgreSQL.)*
- [x] **Fallback:** cache melempar exception, endpoint tetap 200.
- [x] **Role:** auditor tidak bisa menulis; user di luar gudang ditolak.

**Catatan:** tes concurrent paling akurat dijalankan di DB yang sama dengan produksi (misalnya MySQL/PostgreSQL). SQLite in-memory kadang tidak merepresentasikan locking. Tulis keterbatasan ini di PR bila relevan.

---

## BE-16: Verifikasi manual, PR final, AI log

**Verifikasi manual (jalankan sendiri, catat hasilnya)**
- [x] Login sebagai dua user dengan scope berbeda, bandingkan hasil daftar produk.
- [x] Cek header `X-Cache` lewat curl atau Postman: MISS lalu HIT.
- [x] Lakukan movement, lalu pastikan daftar berubah.
- [x] Rusak cache store (host Redis salah atau mock), pastikan tidak ada 500.
- [x] Jalankan seluruh test suite.

**PR final**
- [ ] Design note di deskripsi PR (diperbarui bila ada keputusan yang berubah).
- [x] Commit kecil dan pesan commit yang jelas.
- [x] `AI-LOG.md`: tool apa, di bagian mana, prompt dan output, plus apa yang kamu cek atau ubah dari output AI.
- [x] Ringkasan tertulis "apa yang akan dikerjakan selanjutnya" (misalnya cache warming, metrik hit rate, rate limit, event-based invalidation). *(Lihat bagian 7 di `docs/cache-design.md`.)*
- [x] Tidak ada data asli atau kredensial di repo.

**Latihan walkthrough (tanpa AI)**
- [ ] Jelaskan alur key cache dari request sampai response.
- [ ] Jelaskan alur invalidasi saat transfer.
- [ ] Jelaskan bagaimana stok dijaga tidak negatif saat concurrent.
- [ ] Jelaskan apa yang terjadi saat cache mati.
- [ ] Jelaskan bagaimana kebocoran data antar gudang dicegah.

---

## Jadwal saran

| Hari | Fokus |
|---|---|
| Rabu | BE-00 sampai BE-03 (setup, design note, TTL, scope) + mulai BE-04 |
| Kamis | BE-04 sampai BE-14 (inti backend), sambil mengerjakan frontend |
| Jumat | BE-15, BE-16, rapikan PR, latihan walkthrough |

Kalau waktu mepet, **jangan korbankan**: scope gudang (BE-03), key (BE-05), guard stok (BE-09), invalidasi (BE-12), dan tes isolasi scope. Itu area yang paling berisiko menggugurkan nilai.
