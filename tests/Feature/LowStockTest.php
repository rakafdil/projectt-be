<?php

use App\Models\Product;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('purchasing can see low stock only for accessible warehouses', function () {
    $warehouseA = makeWarehouse('JKT-01');
    $warehouseB = makeWarehouse('SBY-01');
    $category = makeCategory();
    $productLow = Product::query()->create([
        'sku' => 'SKU-LOW',
        'name' => 'Produk Rendah',
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 10,
        'is_active' => true,
    ]);
    $productOk = Product::query()->create([
        'sku' => 'SKU-OK',
        'name' => 'Produk Aman',
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 10,
        'is_active' => true,
    ]);

    seedStock($productLow, $warehouseA, 3); // below reorder level, in scope
    seedStock($productOk, $warehouseA, 10);  // not below
    seedStock($productLow, $warehouseB, 1);  // below but out of scope

    $purchasing = makeUserWithWarehouses(User::ROLE_PURCHASING, [$warehouseA]);
    Sanctum::actingAs($purchasing);

    $response = $this->getJson('/api/stocks/low?per_page=10');

    $response->assertOk();
    $data = $response->json('data');
    expect($data)->toHaveCount(1);
    expect($data[0]['product_id'])->toBe($productLow->id);
    expect($data[0]['warehouse_id'])->toBe($warehouseA->id);
    expect((int) $data[0]['quantity'])->toBe(3);
});

test('low stock result reflects latest stock after movement', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = Product::query()->create([
        'sku' => 'SKU-LOW-2',
        'name' => 'Produk Rendah 2',
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 10,
        'is_active' => true,
    ]);
    seedStock($product, $warehouse, 2);

    $purchasing = makeUserWithWarehouses(User::ROLE_PURCHASING, [$warehouse]);
    Sanctum::actingAs($purchasing);

    $this->getJson('/api/stocks/low')->assertOk()->assertJsonCount(1, 'data');

    $manager = makeUserWithWarehouses(User::ROLE_MANAGER, [$warehouse]);
    Sanctum::actingAs($manager);
    $this->postJson('/api/movements/in', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 20,
        'note' => 'restock',
    ])->assertCreated();

    Sanctum::actingAs($purchasing);
    $this->getJson('/api/stocks/low')->assertOk()->assertJsonCount(0, 'data');
});

test('staff cannot access low stock endpoint', function () {
    $warehouse = makeWarehouse('JKT-01');
    $staff = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);
    Sanctum::actingAs($staff);

    $this->getJson('/api/stocks/low')->assertForbidden();
});
