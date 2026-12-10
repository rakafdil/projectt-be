# RBAC & Warehouse Scope

Kontrol akses memakai **2 lapis yang wajib lolos bersamaan** di setiap request:

1. **RBAC (Role-Based Access Control):** cek aksi/endpoint yang boleh dijalankan oleh role (`staff`, `manager`, `purchasing`, `auditor`).
2. **Warehouse Scope (`user_warehouse`):** cek gudang yang boleh diakses user lewat `$user->activeWarehouseIds()` / `canAccessWarehouse()`. Walau role boleh, gudang di luar scope tetap ditolak (`403`).

## Matriks Akses

| Story | Endpoint / Fitur | staff | manager | purchasing | auditor | Scope Gudang |
|---|---|:---:|:---:|:---:|:---:|---|
| 1 | `POST /api/movements/in` | ✅ | ✅ | 403 | 403 | `warehouse_id` harus milik user |
| 2 | `POST /api/movements/out` | ✅ | ✅ | 403 | 403 | `warehouse_id` harus milik user |
| 3 | `POST /api/movements/transfer` | 403 | ✅ | 403 | 403 | asal & tujuan harus milik user |
| BE-11 | `POST /api/movements/adjust` | 403 | ✅ | 403 | 403 | `warehouse_id` harus milik user |
| 4 | `GET /api/stocks/low` | 403 | ✅ | ✅ | 403 | hanya gudang dalam scope |
| 5 | `GET /api/products` | ✅ | ✅ | ✅ | ✅ | hanya stok gudang dalam scope |
| 6 | `GET /api/products/{product}/movements` | 403 | ✅ | 403 | ✅ | hanya riwayat gudang dalam scope |

## Catatan Keputusan

- **manager**: supervisor operasional gudang yang ditugaskan (boleh baca + mutasi, termasuk transfer/adjust).
- **staff**: operasional harian (`in`/`out`) saja.
- **purchasing**: pantau stok rendah + lihat katalog; tidak boleh mutasi stok.
- **auditor**: read-only audit (riwayat movement & stok); semua endpoint tulis `403`.

## Implementasi (3 lapis)

1. **Route middleware (`role`)**: `app/Http/Middleware/EnsureUserHasRole.php` + alias `role` di `bootstrap/app.php`; dipasang di `routes/api.php`.
2. **Controller/query/cache key**: query pakai `whereIn('warehouse_id', $allowedWarehouseIds)`; filter `warehouse_id` di luar scope -> `403`; daftar produk memasukkan scope+versi gudang ke cache key.
3. **Service (defense-in-depth)**: `StockMovementService` tetap cek role dan `authorizeWarehouse()` sebelum mutasi transaksi.

Sumber kebenaran scope ada di `User::activeWarehouseIds()` / `User::canAccessWarehouse()`.
