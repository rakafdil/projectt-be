# projectt-be (Laravel)

Backend API untuk tes **Multi-Warehouse Inventory & Caching Layer** (Redhub). Fokus: daftar produk + stok per gudang yang di-cache, movement stok yang aman, dan pencegahan kebocoran data antar gudang.

> Frontend terpisah di repo `projectt-fe` (Nuxt 3). Repo ini hanya menyediakan API.

## Dokumen

- [docs/tickets.md](docs/tickets.md) — checklist tiket/acceptance criteria (BE-00 s/d BE-16)
- [docs/cache-design.md](docs/cache-design.md) — design note cache (key, TTL, invalidasi, fallback)
- [docs/database-explain.md](docs/database-explain.md) — penjelasan skema database
- [docs/api.md](docs/api.md) — pemetaan endpoint API (request/response/role)
- [docs/rbac.md](docs/rbac.md) — ringkasan RBAC + warehouse scope
- [project-ai-logs.md](project-ai-logs.md) — log AI gabungan

## Ringkasan Implementasi

Berdasarkan [docs/tickets.md](docs/tickets.md):

- **Auth (Sanctum):** `POST /api/login`, `POST /api/logout`, `GET /api/me`.
- **Daftar produk + stok (cached):** `GET /api/products` dengan filter `category_id`, `warehouse_id`, `search`, `page`, `per_page`; response membawa header `X-Cache: HIT|MISS`.
- **Scope gudang (BE-03):** semua query/mutasi dibatasi `User.activeWarehouseIds()` / `user_warehouse`; akses gudang di luar scope ditolak (403).
- **Cache:** key versioned per gudang (`stock:ver:{warehouse_id}`) + payload filter/page/per_page/scope yang dinormalisasi lalu di-hash; TTL dari `config/stock.php` (`STOCK_CACHE_TTL_SECONDS`).
- **Fallback cache (BE-07):** error cache di-log dan request fallback ke DB (tidak 500).
- **Movement stok:** `in`, `out`, `transfer`, `adjust` via transaksi DB + `lockForUpdate()`; stok tidak boleh negatif.
- **Invalidasi:** bump versi cache gudang terdampak setelah `DB::afterCommit()` (transfer bump 2 gudang).
- **Audit/read:** riwayat movement per produk (`GET /api/products/{product}/movements`, auditor/manager) dan daftar stok di bawah reorder level (`GET /api/stocks/low`, purchasing/manager).

## API (ringkas)

| Method | Endpoint | Role | Keterangan |
|---|---|---|---|
| POST | `/api/login` | public | Login, balikan token Sanctum |
| POST | `/api/logout` | auth | Logout/hapus token aktif |
| GET | `/api/me` | auth | User saat ini |
| GET | `/api/products` | staff, manager, purchasing, auditor | Daftar produk + stok (cached, `X-Cache`) |
| GET | `/api/products/{product}/movements` | auditor, manager | Riwayat movement per produk (scoped) |
| GET | `/api/stocks/low` | purchasing, manager | Stok di bawah `reorder_level` |
| POST | `/api/movements/in` | staff, manager | Barang masuk |
| POST | `/api/movements/out` | staff, manager | Barang keluar (guard stok) |
| POST | `/api/movements/transfer` | manager | Transfer antar gudang (atomik) |
| POST | `/api/movements/adjust` | manager | Koreksi stok (delta, note wajib) |

## Alur Sistem (Mermaid)

Berikut alur sistemnya dalam bentuk diagram **Mermaid** yang terbagi menjadi dua jalur utama: **Read Path** (pengambilan daftar produk dengan *versioned cache* dan *fallback*) serta **Write Path** (pencatatan *movement* stok, *row locking*, dan invalidasi *cache*).

### 1. Alur Read Path: Daftar Produk + Cache + Fallback (`BE-02` s/d `BE-07`)

```mermaid
flowchart TD
    A["Request GET /api/products"] --> B["Ambil allowedWarehouseIds milik User (BE-03)"]
    B --> C{"Filter warehouse_id di luar scope?"}
    C -- Ya --> D["Return 403 Forbidden"]
    C -- Tidak --> E["Ambil versi tiap gudang di scope: stock:ver:{id} (BE-04)"]
    E --> F["Normalisasi filter, page, per_page + versi gudang -> SHA1 Key (BE-05)"]
    F --> G{"Cache::get(key)"}
    G -- Ada (HIT) --> H["Return JSON dari Cache + Header X-Cache: HIT"]
    G -- Kosong (MISS) --> I["Query Database (hanya gudang dalam scope)"]
    I --> J["Simpan ke Cache dengan TTL dari config (BE-02)"]
    J --> K["Return JSON dari DB + Header X-Cache: MISS"]
    G -- Error / Redis Mati --> L["Log::error & Fallback ke DB (BE-07)"]
    L --> M["Return JSON dari DB + Header X-Cache: MISS (200 OK)"]
```

### 2. Alur Write Path: Movement Stok + Lock + Invalidasi (`BE-08` s/d `BE-12`)

```mermaid
flowchart TD
    W1["Request POST Movement (in / out / transfer / adjust)"] --> W2{"Cek Role & Scope Gudang"}
    W2 -- Tidak Berhak / Auditor --> W3["Return 403 Forbidden"]
    W2 -- Valid --> W4["Mulai DB::transaction"]
    W4 --> W5["Lock baris stok: lockForUpdate() (urut warehouse_id jika transfer)"]
    W5 --> W6{"Stok mencukupi?"}
    W6 -- Tidak --> W7["Rollback & Return 422 Unprocessable Entity"]
    W6 -- Ya --> W8["Update tabel stocks & Insert stock_movements"]
    W8 --> W9["Commit Transaksi DB"]
    W9 --> W10["DB::afterCommit -> bumpVersion gudang terdampak (BE-12)"]
    W10 --> W11["Versi naik (v1 -> v2); GET berikutnya otomatis MISS & ambil stok baru"]
```

### Cara Membaca Hubungan Kedua Grafik Saat *Walkthrough*

* **Isolasi Data Terjadi di Awal (`BE-03` & `BE-05`):** Sebelum menyentuh *cache* maupun *database*, sistem selalu mengunci daftar `warehouse_id` berdasarkan relasi `UserWarehouse` milik *user* yang sedang login. Daftar ID gudang beserta nomor versinya ikut di-hash ke dalam *cache key*, sehingga dua *user* dengan akses gudang berbeda tidak akan pernah menghasilkan *key* yang sama.
* **Sinkronisasi Read & Write Lewat Versi (`BE-04` & `BE-12`):** Jalur *Write* tidak pernah menghapus *key* daftar produk secara manual. Setelah transaksi *database* sukses *commit*, jalur *Write* cukup menaikkan angka versi gudang (`v1` menjadi `v2`). Jalur *Read* yang selalu menyertakan versi gudang di dalam *key*-nya otomatis mengalami `MISS` pada *request* berikutnya dan menyegarkan isi *cache* dengan angka stok terbaru.
* **Keamanan Berlapis (`BE-07` & `BE-09`):** Jika Redis mati pada jalur *Read*, blok `try/catch` mengalihkan pembacaan ke *database* agar tetap mengembalikan status `200`. Jika Redis mati pada jalur *Write*, `bumpVersion` gagal secara aman (*logged*) tanpa membatalkan transaksi stok di *database*, dan data *stale* sementara dibatasi oleh nilai **TTL** (`BE-02`).

## Setup Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Atur koneksi DB dan cache di `.env` (contoh: `CACHE_STORE`, `STOCK_CACHE_TTL_SECONDS`), lalu jalankan:

```bash
php artisan migrate --seed
php artisan serve
```

## Testing

```bash
php artisan test --compact
```

> Catatan: konfigurasi PHPUnit default memakai SQLite in-memory. Untuk uji locking concurrency yang representatif, jalankan test concurrency pada DB Postgres/Neon test yang aman.

## Catatan

- Gunakan data *fixture/dummy* saja (tanpa data asli/kredensial).
- Keputusan cache/detail teknis ada di [docs/cache-design.md](docs/cache-design.md). Pemetaan endpoint ada di [docs/api.md](docs/api.md), ringkasan akses ada di [docs/rbac.md](docs/rbac.md).
