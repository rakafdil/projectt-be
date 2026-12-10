<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Matikan query log agar memori tidak bengkak saat insert puluhan ribu baris
        DB::disableQueryLog();

        $now = now();
        $hashedPassword = Hash::make('password');

        // 1. Seed Warehouses (4 aktif + 1 nonaktif untuk menguji edge case BE-03)
        $warehousesData = [
            ['name' => 'Jakarta Central', 'code' => 'JKT-01', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Surabaya Hub', 'code' => 'SBY-01', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bandung Logistics', 'code' => 'BDG-01', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Medan Depot', 'code' => 'MDN-01', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Denpasar Archived', 'code' => 'DPS-99', 'is_active' => false, 'created_at' => $now, 'updated_at' => $now],
        ];
        DB::table('warehouses')->insert($warehousesData);

        $warehouses = Warehouse::pluck('id', 'code'); // ['JKT-01' => 1, ...]

        // 2. Seed Users dengan Role & Scope Gudang Berbeda (BE-00 & BE-03)
        $usersConfig = [
            [
                'name' => 'Manager All Regions',
                'email' => 'manager.all@example.test',
                'role' => User::ROLE_MANAGER,
                'warehouses' => ['JKT-01', 'SBY-01', 'BDG-01', 'MDN-01'],
            ],
            [
                'name' => 'Manager Jakarta',
                'email' => 'manager.jkt@example.test',
                'role' => User::ROLE_MANAGER,
                'warehouses' => ['JKT-01'],
            ],
            [
                'name' => 'Staff Jakarta',
                'email' => 'staff.jkt@example.test',
                'role' => User::ROLE_STAFF,
                'warehouses' => ['JKT-01'],
            ],
            [
                'name' => 'Staff Surabaya',
                'email' => 'staff.sby@example.test',
                'role' => User::ROLE_STAFF,
                'warehouses' => ['SBY-01'],
            ],
            [
                'name' => 'Purchasing Officer',
                'email' => 'purchasing@example.test',
                'role' => User::ROLE_PURCHASING,
                'warehouses' => ['JKT-01', 'SBY-01'],
            ],
            [
                'name' => 'Internal Auditor',
                'email' => 'auditor@example.test',
                'role' => User::ROLE_AUDITOR,
                'warehouses' => ['JKT-01', 'SBY-01', 'BDG-01', 'MDN-01'],
            ],
        ];

        $pivotRows = [];
        foreach ($usersConfig as $cfg) {
            $userId = DB::table('users')->insertGetId([
                'name' => $cfg['name'],
                'email' => $cfg['email'],
                'role' => $cfg['role'],
                'password' => $hashedPassword,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($cfg['warehouses'] as $code) {
                $pivotRows[] = [
                    'user_id' => $userId,
                    'warehouse_id' => $warehouses[$code],
                ];
            }
        }
        DB::table('user_warehouse')->insert($pivotRows);

        // 3. Seed 20 Categories
        $categoryNames = [
            'Electronics',
            'Packaging',
            'Raw Materials',
            'Fasteners & Bolts',
            'Safety Equipment',
            'Office Supplies',
            'Hydraulic Parts',
            'Electrical Cables',
            'Lubricants & Chemicals',
            'Power Tools',
            'Hand Tools',
            'Storage Bins',
            'Barcode & Labels',
            'Shipping Cartons',
            'Pneumatic Valves',
            'Sensors & Switches',
            'Bearings & Gears',
            'Adhesives & Tapes',
            'Cleaning Supplies',
            'Spare Parts',
        ];

        $categoriesData = array_map(fn($name) => [
            'name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ], $categoryNames);
        DB::table('categories')->insert($categoriesData);

        $categoryIds = Category::pluck('id')->all();
        $units = ['pcs', 'box', 'kg', 'roll', 'set', 'liter'];

        // 4. Seed 3.000 Products
        $totalProducts = 3000;
        $productRows = [];

        for ($i = 1; $i <= $totalProducts; $i++) {
            $productRows[] = [
                'sku' => sprintf('PRD-%06d', $i),
                'name' => "Industrial Item #{$i} - " . $categoryNames[$i % count($categoryNames)],
                'category_id' => $categoryIds[$i % count($categoryIds)],
                'unit' => $units[$i % count($units)],
                'reorder_level' => ($i % 5 + 1) * 10, // variasi 10, 20, 30, 40, 50
                'is_active' => $i <= 2950, // 50 produk terakhir nonaktif
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($productRows, 1000) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        $products = Product::select('id', 'reorder_level')->get();
        $allWarehouseIds = $warehouses->values()->all();

        // 5. Seed 15.000 Baris Stock (3.000 produk x 5 gudang)
        $stockRows = [];
        foreach ($products as $index => $product) {
            foreach ($allWarehouseIds as $wIndex => $warehouseId) {
                // Sekitar ~20% dibuat di bawah reorder_level untuk mengetes fitur Purchasing (BE-14)
                $isLowStock = (($index + $wIndex) % 5 === 0);
                $quantity = $isLowStock
                    ? max(0, $product->reorder_level - random_int(1, 10))
                    : $product->reorder_level + random_int(15, 250);

                $stockRows[] = [
                    'product_id' => $product->id,
                    'warehouse_id' => $warehouseId,
                    'quantity' => $quantity,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($stockRows, 1000) as $chunk) {
            DB::table('stocks')->insert($chunk);
        }

        // 6. Seed 30.000 Riwayat StockMovements untuk menguji paginasi Auditor (BE-13)
        $staffIds = User::whereIn('role', [User::ROLE_STAFF, User::ROLE_MANAGER])->pluck('id')->all();
        $productIds = $products->pluck('id')->all();
        $types = ['in', 'out', 'adjust'];
        $movementRows = [];

        for ($m = 1; $m <= 30000; $m++) {
            $type = $types[$m % 3];
            $qty = match ($type) {
                'in' => random_int(10, 100),
                'out' => -random_int(1, 30),
                'adjust' => ($m % 2 === 0 ? 5 : -5),
            };

            $movementRows[] = [
                'product_id' => $productIds[$m % count($productIds)],
                'warehouse_id' => $allWarehouseIds[$m % 4], // hanya gudang aktif
                'type' => $type,
                'quantity' => $qty,
                'note' => "Seeded fixture movement #{$m}",
                'created_by' => $staffIds[$m % count($staffIds)],
                'created_at' => $now->copy()->subMinutes(30000 - $m),
            ];
        }

        foreach (array_chunk($movementRows, 1000) as $chunk) {
            DB::table('stock_movements')->insert($chunk);
        }
    }
}
