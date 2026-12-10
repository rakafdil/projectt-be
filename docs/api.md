# Pemetaan API (`projectt-be`)

Base URL: `/api`  
Auth: Laravel Sanctum Bearer token (`Authorization: Bearer <token>`), kecuali endpoint login.

## Ringkasan Endpoint

| Method | Endpoint | Auth | Role | Deskripsi |
|---|---|---:|---|---|
| POST | `/api/login` | Tidak | public | Login dan dapat token Sanctum |
| POST | `/api/logout` | Ya | user login | Logout (hapus token aktif) |
| GET | `/api/me` | Ya | user login | Ambil data user login |
| GET | `/api/products` | Ya | staff, manager, purchasing, auditor | Daftar produk + stok per gudang (cached, `X-Cache`) |
| GET | `/api/products/{product}/movements` | Ya | auditor, manager | Riwayat movement per produk (scoped gudang) |
| GET | `/api/stocks/low` | Ya | purchasing, manager | Daftar stok di bawah `reorder_level` |
| POST | `/api/movements/in` | Ya | staff, manager | Catat barang masuk |
| POST | `/api/movements/out` | Ya | staff, manager | Catat barang keluar (tolak jika stok kurang) |
| POST | `/api/movements/transfer` | Ya | manager | Transfer stok antar gudang (atomik) |
| POST | `/api/movements/adjust` | Ya | manager | Koreksi stok dengan delta (+/-), note wajib |

## Aturan Akses (wajib)

- **RBAC:** role menentukan endpoint/aksi yang boleh diakses.
- **Warehouse scope:** user hanya boleh melihat/mengubah data pada gudang yang ada di `user_warehouse` (`activeWarehouseIds()`).
- Request ke gudang di luar scope ditolak (`403`).

## Detail Endpoint

### 1) Auth

#### `POST /api/login`
- Body:
  - `email` (required, email)
  - `password` (required, string)
- Response 200:
```json
{
  "token": "<plain-text-token>",
  "user": { "id": 1, "name": "...", "email": "...", "role": "..." }
}
```
- Error: `422` jika kredensial salah/validasi gagal.

#### `POST /api/logout`
- Header: `Authorization: Bearer <token>`
- Response 200:
```json
{ "message": "Logout berhasil." }
```

#### `GET /api/me`
- Header: `Authorization: Bearer <token>`
- Response 200:
```json
{ "data": { "id": 1, "name": "...", "email": "...", "role": "..." } }
```

### 2) Produk & Stok

#### `GET /api/products`
- Role: `staff, manager, purchasing, auditor`
- Query:
  - `category_id` (optional, integer)
  - `warehouse_id` (optional, integer, harus dalam scope user)
  - `search` (optional, string, max 100; cari nama/SKU)
  - `page` (optional, integer >= 1)
  - `per_page` (optional, integer 1..`stock.max_per_page`)
- Header response: `X-Cache: HIT|MISS`
- Response 200: paginator JSON Laravel berisi produk + relasi `stocks` (hanya gudang dalam scope/target).
- Error: `403` jika `warehouse_id` di luar scope.

#### `GET /api/stocks/low`
- Role: `purchasing, manager`
- Query:
  - `warehouse_id` (optional, integer, harus dalam scope user)
  - `per_page` (optional, integer 1..`stock.max_per_page`)
- Response 200: paginator JSON dengan data stok yang `quantity < products.reorder_level` (produk aktif), termasuk info produk/gudang.
- Error: `403` jika `warehouse_id` di luar scope.

#### `GET /api/products/{product}/movements`
- Role: `auditor, manager`
- Query:
  - `warehouse_id` (optional, integer, harus dalam scope user)
  - `page` (optional, integer >= 1)
  - `per_page` (optional, integer 1..`stock.max_per_page`)
- Response 200: paginator JSON movement (terbaru dulu), termasuk relasi `warehouse` dan `creator`.
- Error: `403` jika role tidak boleh / `warehouse_id` di luar scope.

### 3) Movement Stok

> Semua endpoint movement butuh auth + role yang sesuai + warehouse scope. Movement dicatat append-only.

#### `POST /api/movements/in`
- Role: `staff, manager`
- Body:
  - `product_id` (required, integer)
  - `warehouse_id` (required, integer)
  - `quantity` (required, integer, min 1)
  - `note` (optional, string, max 500)
- Response 201:
```json
{ "data": { "id": 1, "type": "in", "quantity": 5, "...": "..." } }
```

#### `POST /api/movements/out`
- Role: `staff, manager`
- Body: sama seperti `in`
- Response 201: movement `out` (quantity disimpan negatif sebagai delta).
- Error: `422` jika stok tidak mencukupi.

#### `POST /api/movements/transfer`
- Role: `manager`
- Body:
  - `product_id` (required, integer)
  - `from_warehouse_id` (required, integer)
  - `to_warehouse_id` (required, integer, berbeda dari asal)
  - `quantity` (required, integer, min 1)
  - `note` (optional, string, max 500)
- Response 201:
```json
{ "data": { "out": { "...": "..." }, "in": { "...": "..." } } }
```
- Error: `403` jika salah satu gudang di luar scope; `422` jika stok asal kurang.

#### `POST /api/movements/adjust`
- Role: `manager`
- Body:
  - `product_id` (required, integer)
  - `warehouse_id` (required, integer)
  - `quantity` (required, integer, delta `+/-`, tidak boleh 0)
  - `note` (required, string, max 500)
- Response 201: movement `adjust`.
- Error: `422` jika hasil akhir stok negatif / delta 0.

## Catatan Teknis

- Endpoint list produk memakai cache versioned per gudang + header `X-Cache`.
- Movement menulis dalam transaksi DB, lock baris stok (`lockForUpdate()`), dan bump versi cache setelah commit.
- Endpoint audit/low-stock membaca langsung dari DB (tanpa cache) agar data terbaru.
