# AI Usage Logs (`projectt-be`)

Dokumen ini mencatat seluruh riwayat penggunaan alat bantu AI selama pengerjaan tes **Multi-Warehouse Inventory & Caching Layer**, sesuai dengan aturan transparansi penggunaan AI pada spesifikasi tes.

* **Periode Pengerjaan:** 8 – 11 Desember 2026
* **Alat Bantu AI yang Digunakan:**
  1. **Claude (Anthropic)** — Analisis spesifikasi tes, pemahaman konsep dasar, pembuatan rencana kerja/tiket (`BACKEND-TICKETS.md`), dan aturan agen (`AGENTS.md`).
  2. **Google Gemini (Gemini 3 Flash)** — Perancangan arsitektur *caching*, ERD & migrasi database, implementasi *service* (`StockCacheService`, `StockMovementService`), RBAC, serta *seeder*.
  3. **OpenCode (Coding Agent)** — Eksekusi implementasi di *codebase*, pemformatan kode (`pint`), pengujian otomatis, dan pengelolaan Git/Pull Request.
  4. **Antigravity (Gemini 4 Hydrogen)** — Penambahan tes konkurensi paralel PostgreSQL (`BE-09`, `BE-10`, `BE-15`), eksekusi verifikasi manual HTTP (`BE-16`), serta pembaruan checklist tiket dan *design note*.
* **Kebijakan Data & Keamanan:** Seluruh interaksi hanya menggunakan data *fixture* tiruan (*dummy data*). Tidak ada data asli perusahaan, kredensial produksi, maupun data pelanggan yang dimasukkan ke dalam *prompt*.

---

## Ringkasan Penggunaan AI per Tool

| No | Tool | Tanggal | Fokus Penggunaan | Verifikasi & Tindakan Korektif |
| :--- | :--- | :--- | :--- | :--- |
| 1 | **Claude** | 8 Des 2026 | Memahami dokumen tes PDF, menyusun *backlog* tiket (`BE-00` s/d `BE-16`), dan merancang instruksi `AGENTS.md`. | Mengoreksi kesalahan penanggalan/hari pada jadwal pengerjaan yang dibuat AI dan memisahkan `AGENTS.md` menjadi dua repositori (`projectt-be` & `projectt-fe`). |
| 2 | **Google Gemini** | 8 – 10 Des 2026 | Desain *versioned cache key*, ERD & migrasi, implementasi *service* transaksi & RBAC, *bulk seeder*, serta penyusunan *Design Note*. | Menyesuaikan nilai TTL default (`120s`), menambahkan *guard* SQLite untuk `CHECK` constraint, memisahkan `Cache::get/put` agar header `X-Cache` akurat, dan menguji normalisasi key di `tinker`. |
| 3 | **OpenCode** | 10 Des 2026 | Penerapan kode ke *codebase*, pembuatan commit kecil per fitur, serta pembukaan PR #3, #4, #5, #6, dan #7. | Memeriksa seluruh *diff* kode, menjalankan `vendor/bin/pint` dan `php artisan test --compact`, serta menyesuaikan RBAC riwayat movement ke `auditor,manager`. |
| 4 | **Antigravity** | 11 Des 2026 | Tes konkurensi paralel PostgreSQL (`BE-09`, `BE-10`, `BE-15`), verifikasi manual HTTP (`BE-16`), serta pembaruan `docs/tickets.md` & `docs/cache-design.md`. | Menjalankan `pint`, `php artisan test --compact` (22 passed, 3 skipped), `pest -c phpunit.concurrency.xml` di PostgreSQL (2 passed), serta uji HTTP `curl`/PowerShell untuk scope 2 user, `X-Cache`, invalidasi, dan fallback Redis mati. |

---

## 1. OpenCode (Coding Agent)

Catatan eksekusi langsung pada repositori `projectt-be` menggunakan data *fixture/dummy*.

### Entry 1 — Implementasi Fitur, RBAC, & Pull Request
* **Tanggal:** 10 Desember 2026
* **Tool:** OpenCode (Agent)
* **Branch / PR Terkait:** `feat/cache` (PR #3), `feat/be-13-movement-history` (PR #4), `feat/be-14-low-stock` (PR #5), `feat/be-15-concurrency-test` (PR #6), `feat/auth-sanctum` (PR #7)
* **Ringkasan Prompt yang Digunakan:**
  * *"analyze codebase and tick the ticket document, make commit carefully..."*
  * *"bentar jangan di-commit dulu..."* (koreksi aturan RBAC pada riwayat *movement*)
  * *"sesuai yg ada di @docs/rbac.md , terapkan semua yang relevan dengan branch ini dulu lalu commit kecil kecil dulu"*
  * *"buatin PR untuk branch ini ke main"*
  * *"buat branch baru untuk implementasi @docs/rbac.md dan lanjutin implementasi @docs/tickets.md"*
  * *"uncommit terus commit lagi karena bagian BE-01... udah"*
  * *"okay sekarang push + buat PR"*
  * *"lanjut implementasi"* / *"lanjut tes, udah pake NeonDB kok"* / *"iya gapapa, terus buatin auth juga dong"*
* **Output AI yang Digunakan:** Draf perubahan kode, pembaruan status tiket, dan deskripsi PR (tercatat pada riwayat commit PR #3, #4, #5, #6, dan #7).
* **Verifikasi Mandiri:**
  * Membaca ulang setiap *diff* file yang dihasilkan.
  * Menjalankan *code formatter* via `vendor/bin/pint --dirty --format agent`.
  * Menjalankan seluruh *test suite* via `php artisan test --compact` (seluruh tes lulus).
  * Menjalankan test concurrency terhadap NeonDB dev dengan config override (PASS, 1 test, 3 assertions; catatan: simulasi berurutan, bukan race paralel penuh).
  * Memeriksa kebersihan riwayat commit menggunakan `git status` dan `git log`.
* **Perubahan / Penolakan terhadap Output AI:**
  * Memecah perubahan menjadi beberapa *commit* kecil per *concern*.
  * Membatalkan *commit* awal ketika ditemukan ketidaksesuaian aturan akses.
  * Menyesuaikan otorisasi endpoint riwayat *movement* agar dapat diakses oleh `auditor` maupun `manager` sesuai `@docs/rbac.md` (bukan `auditor` saja).
  * Menolak pencentangan item verifikasi manual sebelum dijalankan secara langsung.
  * Tidak menjalankan test terhadap NeonDB sebelum ada konfirmasi; memberi peringatan risiko `RefreshDatabase` mengosongkan data DB target.

---

## 2. Claude (Anthropic)

Catatan sesi konsultasi awal untuk memahami spesifikasi tes, menyusun rencana kerja, dan menyiapkan panduan *agent*.

### Informasi Sesi & Data
* **Tanggal:** 8 Desember 2026 (`claude.ai`)
* **Dokumen yang Diunggah:** `redhub-fullstack-test-caching-red.pdf` (dokumen soal tes). Tidak ada kredensial, isi `.env`, token, maupun kode sumber repositori yang dibagikan pada sesi ini.

### Log Detail Sesi

1. **Entri 1 — Analisis Spesifikasi Tes (PDF)**
   * **Prompt:** *(mengunggah PDF)* *"jelaskan apa yang ada di pdf ini karena aku ngerasa ini bisa fully pake AI karena udah lengkap kan. nah gimana caranya ngerjain bagian yang ga ada AI-nya? ini konteksnya tes internship yang deadline-nya jumat besok"*
   * **Output AI:** Ringkasan data model, 6 persyaratan backend, 4 persyaratan frontend, deliverable harian, serta strategi menghadapi sesi *walkthrough* tanpa AI.
   * **Koreksi:** Jadwal pengerjaan pada respons ini salah hari (lihat Entri 2) sehingga diabaikan.

2. **Entri 2 — Klarifikasi Format Walkthrough**
   * **Prompt:** *"walkthrough ini dijelasin di kodenya atau markdown?"*
   * **Output AI:** Penjelasan bahwa *walkthrough* merupakan sesi presentasi/tanya jawab lisan setelah pengerjaan selesai beserta tips persiapannya.
   * **Kesalahan AI yang Ditemukan:** AI keliru mengasumsikan hari saat itu adalah Rabu, padahal **Kamis, 8 Desember 2026** (deadline Jumat besok). Jadwal kemudian disesuaikan ulang di `BACKEND-TICKETS.md`.

3. **Entri 3 — Arsitektur Cache Driver Laravel**
   * **Prompt:** *"ini cache-nya berarti pake laravel bukan pake external ya?"*
   * **Output AI:** Penjelasan cara kerja antarmuka `Cache` di Laravel terhadap berbagai *driver* (`file`, `database`, `redis`), alasan *versioned key* lebih portabel dibanding `Cache::tags()`, serta saran pengujian *fallback* saat cache gagal.

4. **Entri 4 — Pemahaman Review Snippet & Cache Driver**
   * **Prompt:** *"aku ga paham review snippet ini apa maksudnya. terus cache drive juga. jelasin dengan bahasa sederhana apa yg harus kulakuin, ini dikerjain di mana"*
   * **Output AI:** Penjelasan empat kelemahan pada *snippet* Hari 1 (tanpa *warehouse scope*, tanpa `per_page`, tanpa invalidasi saat *movement*, TTL *hardcoded*), cara mengecek `CACHE_STORE` / `config('cache.default')`, dan penempatan hasil *review* di deskripsi PR.

5. **Entri 5 — Pembuatan Backlog Tiket Backend**
   * **Prompt:** *"buatin markdown ticketing untuk backend-nya"*
   * **Output AI:** Draf `BACKEND-TICKETS.md` berisi 17 tiket (`BE-00` sampai `BE-16`) lengkap dengan langkah pengerjaan, *acceptance criteria*, dan pertanyaan latihan *walkthrough*.

6. **Entri 6 — Konvensi Instruksi Agen (`AGENTS.md`)**
   * **Prompt:** *"ini aturan agents better taruh di AGENTS.md ga sih? kayak bikin PR, dsb.. tolong bikinin markdownnya"*
   * **Output AI:** Draf panduan `AGENTS.md` yang merangkum batasan aturan tes, format commit, standar PR, dan aturan pencatatan log AI.

7. **Entri 7 — Pemisahan Instruksi Backend & Frontend**
   * **Prompt:** *"ini dua repo yang beda kan ya? be dan fe-nya?"* lalu *"iya pecah aja"*
   * **Output AI:** Memecah panduan menjadi `projectt-be/AGENTS.md` dan `projectt-fe/AGENTS.md` sesuai karakteristik masing-masing repositori.

8. **Entri 8 — Penyusunan Log Sesi Claude**
   * **Prompt:** *"buatin AI-log untuk chat ini"*, lalu *"engga usah FILL IN gitu, terus pake bahasa seadanya (indonesia) sesuai yg kukirim"*
   * **Output AI:** Dokumentasi riwayat percakapan Claude beserta koreksi jadwal `BACKEND-TICKETS.md` (menandai `BE-13` dan `BE-14` sebagai prioritas setelah inti *caching* selesai).

---

## 3. Google Gemini (Gemini 3 Flash)

Catatan sesi perancangan teknis, implementasi kode backend, skema database, dan skrip pengujian.

### Log Detail Sesi (Kronologis)

1. **Sesi 1 (8 Desember 2026) — Konsep TTL & Perannya dalam Arsitektur (`BE-01`, `BE-02`)**
   * **Prompt:** *"TTL yang dimaksud ini apa ya? [melampirkan daftar tiket BE-00 sampai BE-16]"*
   * **Output AI:** Penjelasan definisi TTL, fungsinya sebagai batas maksimal data *stale* dan pembersih *orphaned keys*, serta alasan key versi (`stock:ver:{id}`) tidak diberi TTL pendek.
   * **Verifikasi:** Memastikan TTL dibaca dari `.env` (`STOCK_CACHE_TTL=120`) melalui `config/stock.php`.

2. **Sesi 2 (9 Desember 2026) — Implementasi Caching Backend & Frontend (`BE-02`, `BE-04` s/d `BE-07`)**
   * **Prompt:** *"gimana implementasi ttl sama cache-nya? coba kamu kasih contoh [melampirkan dokumen redhub-fullstack-test-caching-red.pdf]"*
   * **Output AI:** Kode `config/stock.php`, `StockCacheService.php`, `ProductStockController.php` dengan header `X-Cache`, invalidasi via `DB::afterCommit()`, dan contoh *client-side cache* di Pinia (`stores/stock.ts`).
   * **Verifikasi:** Memastikan seluruh akses *cache* dibungkus `try/catch` agar kegagalan Redis tidak menyebabkan error `500`.

3. **Sesi 3 (9 Desember 2026) — Pendalaman Konsep Caching & Diagram Alur (`BE-01`)**
   * **Prompt:** *"jelasin lagi dong gimana ini teknis-teknis tentang caching, jujur ga paham ... kasih penjelasan yg relevan di youtube ... buatin alurnya jadi graph"*
   * **Output AI:** Simulasi alur `MISS` → `HIT` → invalidasi versi, daftar referensi video teknis, dan dua diagram alur **Mermaid** (*Read Path* dan *Write Path*).
   * **Verifikasi:** Mengadopsi diagram alur ke dalam *Design Note* deskripsi PR.

4. **Sesi 4 (9 Desember 2026) — Scope vs Filter, Pinia vs React Query, & Normalisasi SHA-1**
   * **Prompt:** *"scope yang dimaksud ini apakah berarti gabungan antara filter yang ada pada daftar produk? ... apakah pinia itu sama kek react-query? ... kenapa version key enggak dihapus? ... apakah SHA-1 di-decode? ... berarti sha1 bukan di-decode melainkan dinormalisasi? ... version cuma 1 stock aja sedangkan list lebih spesifik? ... kenapa namanya stock bukan product?"*
   * **Output AI:** Penjelasan pemisahan antara *scope* otorisasi (`user_warehouse`) dan *filter* query, perbandingan Pinia vs TanStack Query, serta sifat satu arah fungsi *hash* SHA-1 yang mengandalkan normalisasi input (`sort`, `ksort`, *type casting*).
   * **Verifikasi:** Menguji langsung di `php artisan tinker` bahwa urutan parameter berbeda menghasilkan *key* SHA-1 yang identik setelah dinormalisasi.

5. **Sesi 5 (10 Desember 2026) — Skema Database, Migrasi, Model, & Seeder Performa (`BE-00`)**
   * **Prompt:** *"okay deh, sekarang buatin skema dan penjelasan database serta kode model + migrations-nya ... buatin seeder yang datanya banyak sehingga bisa keliatan performa caching-nya"*
   * **Output AI:** ERD, 5 file migrasi (`users.role`, `warehouses`, `user_warehouse`, `categories`, `products`, `stocks`, `stock_movements`), 6 model Eloquent, dan `DatabaseSeeder` (*bulk insert* 3.000 produk, 15.000 baris stok, 30.000 *movements*, dan 6 akun uji).
   * **Verifikasi:** Menjalankan `php artisan migrate:fresh --seed` dan memastikan *guard* `DB::getDriverName() !== 'sqlite'` melindungi kompatibilitas pengujian SQLite.

6. **Sesi 6 (10 Desember 2026) — Design Note PR & Tracing Alur Variabel (`BE-01`, `BE-06`)**
   * **Prompt:** *"ini apa isinya? apakah lebih better stock buat di-cache? ... jadi design note-nya bakal kayak gimana isinya ... buatin biar bisa tau gimana data/value yang ngalir, kasih contoh alur kode valuenya apa isinya"*
   * **Output AI:** Template *Design Note* lengkap (skema key, alasan TTL, strategi invalidasi, data yang tidak di-cache, serta review 4 temuan *snippet* AI) dan simulasi nilai variabel di setiap tahap `StockCacheService`.
   * **Verifikasi:** Menyesuaikan narasi *Design Note* agar sesuai dengan keputusan implementasi akhir di PR.

7. **Sesi 7 (10 Desember 2026) — Movement Service, Row Locking, & RBAC (`BE-03`, `BE-08` s/d `BE-14`)**
   * **Prompt:** *"ini buatin lengkapnya [StockMovementService] ... jelasin dengan alur value variable kode lockOrCreateStock ... ini rbac-nya gimana berdasarkan 7 user stories"*
   * **Output AI:** Implementasi `StockMovementService.php` (`recordIn`, `recordOut`, `recordTransfer`, `recordAdjust`) dengan `lockForUpdate()`, pengurutan kunci `min`/`max` `warehouse_id` saat transfer untuk mencegah *deadlock*, penanganan `QueryException` pada `lockOrCreateStock()`, *middleware* `EnsureUserHasRole`, serta `LowStockController` dan `MovementHistoryController`.
   * **Verifikasi:** Memastikan otorisasi dua lapis (*role* + *warehouse scope*) berjalan konsisten di seluruh endpoint baca maupun tulis.

8. **Sesi 8 (10 Desember 2026) — Skrip Verifikasi Otomatis PowerShell (`BE-15`, `BE-16`)**
   * **Prompt:** *"buatin script tes di powershell [melampirkan output php artisan route:list]"*
   * **Output AI:** Skrip `test-api.ps1` untuk menguji header `X-Cache: MISS/HIT`, isolasi *scope* (`403`), seluruh mutasi stok, RBAC `auditor` & `purchasing`, serta simulasi 4 *request* paralel untuk menguji *concurrent shipment guard*.
   * **Verifikasi:** Menjalankan skrip verifikasi terhadap server lokal untuk memastikan seluruh skenario pengujian lulus.

---

## 4. Antigravity (Coding Agent)

Catatan eksekusi lanjutan untuk penyelesaian tes konkurensi paralel dan verifikasi manual akhir menggunakan data *fixture* seeder.

### Entry 1 — Tes Konkurensi Paralel, Verifikasi Manual (`BE-16`), & Pembaruan Dokumen
* **Tanggal:** 11 Desember 2026
* **Tool:** Antigravity (Gemini 4 Hydrogen)
* **Branch Terkait:** `test/be-15-be-16-concurrency-verification`
* **Ringkasan Prompt yang Digunakan:**
  * *"pada @docs/tickets.md ada beberapa yang belum untuk tes dan verifikasi, laksanakan. buat branch baru kalo ada perubahan file dengan nama berdasarkan apa yang akan dilakukan"*
  * *"tambahin bagianmu dan benerin formatnya biar lebih rapi @project-ai-logs.md"*
* **Output AI yang Digunakan:**
  * Menambahkan `tests/Concurrency/ConcurrencyStockTest.php` (2 tes proses paralel via `Symfony\Component\Process\Process` untuk shipment melebihi stok dan transfer dua arah berlawanan tanpa *deadlock*) beserta `phpunit.concurrency.xml`, pembaruan `phpunit.xml`, dan `tests/Pest.php`.
  * Memperbarui status checklist pada `docs/tickets.md` (BE-00, BE-09, BE-10, BE-15, dan verifikasi manual BE-16) serta menambahkan bagian *Lingkungan & Apa yang Akan Dikerjakan Selanjutnya* di `docs/cache-design.md`.
  * Merapikan format `project-ai-logs.md` dan menambahkan catatan sesi ini.
* **Verifikasi yang Dijalankan:**
  * Menjalankan *formatter* `php vendor/bin/pint --dirty --format agent` (`passed`).
  * Menjalankan test suite default (SQLite `:memory:`): `php artisan test --compact` (`22 passed`, `3 skipped`, `106 assertions`).
  * Menjalankan tes konkurensi paralel terhadap PostgreSQL: `php vendor/bin/pest -c phpunit.concurrency.xml` (`2 passed`, `10 assertions`).
  * Menjalankan verifikasi manual HTTP (`BE-16`) terhadap `php artisan serve` + PostgreSQL + Redis:
    * Isolasi 2 user (`staff.jkt@example.test` hanya melihat `warehouse_id: 2`, `staff.sby@example.test` hanya melihat `warehouse_id: 3`).
    * Header `X-Cache`: request pertama `MISS`, request kedua `HIT`.
    * Invalidasi movement: setelah `POST /api/movements/in` (`201`), request berikutnya kembali `X-Cache: MISS` dengan stok bertambah (`21` → `22`), lalu dikembalikan dengan `out` `1`.
    * Simulasi Redis mati (`REDIS_PORT=59999`): `GET /api/products?per_page=1` tetap mengembalikan `200 OK` dengan `X-Cache: MISS`.
* **Perubahan / Tindak Lanjut Pemilik Repo:**
  * Pemilik repo perlu meninjau *diff* pada branch `test/be-15-be-16-concurrency-verification`, melakukan latihan *walkthrough* tanpa AI, serta melengkapi deskripsi PR final saat membuka PR.



