<?php

use App\Models\StockMovement;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('auditor can read product movement history scoped to accessible warehouses', function () {
    $warehouseA = makeWarehouse('JKT-01');
    $warehouseB = makeWarehouse('SBY-01');
    $category = makeCategory();
    $product = makeProduct($category);
    $staff = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouseA, $warehouseB]);

    StockMovement::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouseA->id,
        'type' => StockMovement::TYPE_IN,
        'quantity' => 10,
        'note' => 'visible',
        'created_by' => $staff->id,
        'created_at' => now()->subMinute(),
    ]);
    StockMovement::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouseB->id,
        'type' => StockMovement::TYPE_OUT,
        'quantity' => -2,
        'note' => 'hidden',
        'created_by' => $staff->id,
        'created_at' => now(),
    ]);

    $auditor = makeUserWithWarehouses(User::ROLE_AUDITOR, [$warehouseA]);
    Sanctum::actingAs($auditor);

    $response = $this->getJson("/api/products/{$product->id}/movements?per_page=10");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.note'))->toBe('visible');
    expect($response->json('data.0.warehouse_id'))->toBe($warehouseA->id);
});

test('manager can read product movement history', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    $manager = makeUserWithWarehouses(User::ROLE_MANAGER, [$warehouse]);

    Sanctum::actingAs($manager);

    $this->getJson("/api/products/{$product->id}/movements")
        ->assertOk();
});

test('staff cannot read product movement history', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    $staff = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($staff);

    $this->getJson("/api/products/{$product->id}/movements")
        ->assertForbidden();
});

test('auditor cannot create stock movement', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouse, 10);
    $auditor = makeUserWithWarehouses(User::ROLE_AUDITOR, [$warehouse]);

    Sanctum::actingAs($auditor);

    $this->postJson('/api/movements/in', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ])->assertForbidden();
});
