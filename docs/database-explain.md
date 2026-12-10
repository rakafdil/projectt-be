### 1. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    warehouses ||--o{ user_warehouse : "accessible by"
    categories ||--o{ products : "categorizes"
    products ||--o{ stocks : "tracked in"
    warehouses ||--o{ stocks : "holds"
    products ||--o{ stock_movements : "recorded in"
    warehouses ||--o{ stock_movements : "occurs at"
    users ||--o{ user_warehouse : "assigned to"
    users ||--o{ stock_movements : "created by"

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "staff|manager|purchasing|auditor"
        timestamps created_at_updated_at
    }

    warehouses {
        bigint id PK
        string name
        string code UK
        boolean is_active
        timestamps created_at_updated_at
    }

    user_warehouse {
        bigint user_id PK,FK
        bigint warehouse_id PK,FK
    }

    categories {
        bigint id PK
        string name
        timestamps created_at_updated_at
    }

    products {
        bigint id PK
        string sku UK
        string name
        bigint category_id FK
        string unit
        int reorder_level
        boolean is_active
        timestamps created_at_updated_at
    }

    stocks {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        int quantity "CHECK >= 0, UK(product_id, warehouse_id)"
        timestamps created_at_updated_at
    }

    stock_movements {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        string type "in|out|transfer|adjust"
        int quantity "signed delta"
        text note "nullable"
        bigint created_by FK
        timestamp created_at "append-only"
    }

```

---

### 2. Penjelasan Keputusan Desain Database

#### **Isolasi Akses Gudang (`user_warehouse` & `BE-03`):** 
Relasi *many-to-many* antara `users` dan `warehouses` disimpan pada tabel pivot `user_warehouse` dengan *composite primary key* `(user_id, warehouse_id)` agar tidak ada penugasan ganda. Helper `activeWarehouseIds()` di model `User` menjadi satu-satunya sumber kebenaran (*single source of truth*) untuk membatasi *query* maupun mutasi data.


#### **Perlindungan Stok Anti-Negatif:**

* Kombinasi `(product_id, warehouse_id)` dikunci dengan `UNIQUE` index sehingga setiap produk hanya memiliki tepat satu baris stok per gudang.


* Kolom `id` tetap disertakan agar Eloquent mudah melakukan *row-level locking* (`Stock::where(...)->lockForUpdate()->first()`).
* Kolom `quantity` memakai tipe `unsignedInteger` sekaligus constraint level database `CHECK (quantity >= 0)` sebagai lapis pengaman terakhir di luar kode PHP.



#### **Audit Trail Append-Only:**

* Tabel `stock_movements` tidak memiliki kolom `updated_at`, dan modelnya memblokir event `updating` serta `deleting` agar histori mutasi bersifat *append-only* (tidak bisa diubah atau dihapus).


* Karena skema hanya memiliki satu kolom `warehouse_id` per baris movement, transaksi **`transfer`** dicatat sebagai **sepasang baris** dalam satu `DB::transaction`: satu baris `type = 'transfer'` dengan `quantity` negatif (`-qty`) pada gudang asal dan satu baris `type = 'transfer'` dengan `quantity` positif (`+qty`) pada gudang tujuan.


* Untuk **`adjust`**, `quantity` menyimpan selisih perubahan (`+delta` atau `-delta`) sehingga jumlah seluruh histori movement per gudang tetap konsisten dengan saldo `stocks.quantity`.

### 3. Account Seed
| Email                     | Role       | Akses Gudang (Scope)           | Skenario Pengujian                                                        |
| ------------------------- | ---------- | ------------------------------ | ------------------------------------------------------------------------- |
| manager.all\@example.test | manager    | JKT-01, SBY-01, BDG-01, MDN-01 | Melihat agregat stok 4 gudang sekaligus & melakukan transfer antar gudang |
| manager.jkt\@example.test | manager    | JKT-01                         | Hanya melihat JKT-01; harus ditolak (403) jika filter SBY-01              |
| staff.jkt\@example.test   | staff      | JKT-01                         | Berbagi cache HIT dengan manager.jkt untuk read list; input in/out        |
| staff.sby\@example.test   | staff      | SBY-01                         | Menguji isolasi cache (tidak pernah melihat stok JKT-01)                  |
| purchasing\@example.test  | purchasing | JKT-01, SBY-01                 | Menguji daftar produk di bawah reorder_level pada 2 gudang                |
| auditor\@example.test     | auditor    | Semua gudang aktif             | Membaca 30.000 riwayat movement; wajib 403 saat POST movement             |