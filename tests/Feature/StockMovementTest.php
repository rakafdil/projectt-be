<?php

use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('movement in adds stock and creates append-only movement', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouse, 10);
    $user = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/movements/in', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'note' => 'restock',
    ]);

    $response->assertCreated();
    expect($response->json('data.type'))->toBe('in');
    expect($response->json('data.quantity'))->toBe(5);
    expect($response->json('data.created_by'))->toBe($user->id);

    $stock = Stock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->first();
    expect($stock->quantity)->toBe(15);
    expect(StockMovement::query()->count())->toBe(1);
});

test('movement out rejects quantity above available stock', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouse, 3);
    $user = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/movements/out', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['quantity']);

    $stock = Stock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->first();
    expect($stock->quantity)->toBe(3);
    expect(StockMovement::query()->count())->toBe(0);
});

test('transfer moves stock atomically and bumps both warehouses cache', function () {
    $from = makeWarehouse('JKT-01');
    $to = makeWarehouse('SBY-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $from, 10);
    seedStock($product, $to, 2);
    $user = makeUserWithWarehouses(User::ROLE_MANAGER, [$from, $to]);

    Sanctum::actingAs($user);

    $firstList = $this->getJson('/api/products?warehouse_id='.$from->id);
    $firstList->assertOk()->assertHeader('X-Cache', 'MISS');
    $this->getJson('/api/products?warehouse_id='.$from->id)->assertOk()->assertHeader('X-Cache', 'HIT');

    $response = $this->postJson('/api/movements/transfer', [
        'product_id' => $product->id,
        'from_warehouse_id' => $from->id,
        'to_warehouse_id' => $to->id,
        'quantity' => 4,
        'note' => 'rebalance',
    ]);

    $response->assertCreated();
    expect($response->json('data.out.quantity'))->toBe(-4);
    expect($response->json('data.in.quantity'))->toBe(4);
    expect($response->json('data.out.type'))->toBe('transfer');
    expect($response->json('data.in.type'))->toBe('transfer');

    expect(Stock::query()->where('product_id', $product->id)->where('warehouse_id', $from->id)->value('quantity'))->toBe(6);
    expect(Stock::query()->where('product_id', $product->id)->where('warehouse_id', $to->id)->value('quantity'))->toBe(6);
    expect(StockMovement::query()->count())->toBe(2);

    // invalidation: versi gudang asal naik sehingga cache list jadi MISS dengan angka baru
    $after = $this->getJson('/api/products?warehouse_id='.$from->id);
    $after->assertOk()->assertHeader('X-Cache', 'MISS');
    expect($after->json('data.0.stocks.0.quantity'))->toBe(6);
});

test('adjust requires note and rejects negative result', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouse, 5);
    $user = makeUserWithWarehouses(User::ROLE_MANAGER, [$warehouse]);

    Sanctum::actingAs($user);

    $missingNote = $this->postJson('/api/movements/adjust', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => -2,
        'note' => '',
    ]);
    $missingNote->assertStatus(422);

    $negativeResult = $this->postJson('/api/movements/adjust', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => -10,
        'note' => 'stock opname',
    ]);
    $negativeResult->assertStatus(422);
    $negativeResult->assertJsonValidationErrors(['quantity']);

    expect(Stock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('quantity'))->toBe(5);
    expect(StockMovement::query()->count())->toBe(0);
});

test('auditor cannot create movement and user cannot access other warehouse', function () {
    $warehouseA = makeWarehouse('JKT-01');
    $warehouseB = makeWarehouse('SBY-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouseB, 10);

    $auditor = makeUserWithWarehouses(User::ROLE_AUDITOR, [$warehouseA, $warehouseB]);
    Sanctum::actingAs($auditor);
    $this->postJson('/api/movements/in', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouseA->id,
        'quantity' => 1,
    ])->assertStatus(403);

    $staffA = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouseA]);
    Sanctum::actingAs($staffA);
    $this->postJson('/api/movements/out', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouseB->id,
        'quantity' => 1,
    ])->assertStatus(403);

    expect(StockMovement::query()->count())->toBe(0);
    expect(Stock::query()->where('warehouse_id', $warehouseB->id)->value('quantity'))->toBe(10);
});
