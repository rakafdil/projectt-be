<?php

use App\Models\Stock;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

test('product list returns MISS then HIT with same payload', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    Stock::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 50,
    ]);
    $user = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($user);

    $first = $this->getJson('/api/products?per_page=10&page=1');
    $second = $this->getJson('/api/products?per_page=10&page=1');

    $first->assertOk();
    $second->assertOk();
    $first->assertHeader('X-Cache', 'MISS');
    $second->assertHeader('X-Cache', 'HIT');
    expect($second->json('data'))->toBe($first->json('data'));
    expect($first->json('data.0.sku'))->toBe('SKU-001');
    expect($first->json('data.0.stocks.0.quantity'))->toBe(50);
});

test('users with different warehouse scope do not share cache or data', function () {
    $warehouseA = makeWarehouse('JKT-01');
    $warehouseB = makeWarehouse('SBY-01');
    $category = makeCategory();
    $product = makeProduct($category);
    Stock::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 11]);
    Stock::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouseB->id, 'quantity' => 99]);

    $userA = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouseA]);
    $userB = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouseB]);

    Sanctum::actingAs($userA);
    $responseA = $this->getJson('/api/products');
    Sanctum::actingAs($userB);
    $responseB = $this->getJson('/api/products');

    $responseA->assertOk()->assertHeader('X-Cache', 'MISS');
    $responseB->assertOk()->assertHeader('X-Cache', 'MISS');

    $idsA = collect($responseA->json('data.0.stocks'))->pluck('warehouse_id')->all();
    $idsB = collect($responseB->json('data.0.stocks'))->pluck('warehouse_id')->all();

    expect($idsA)->toBe([$warehouseA->id]);
    expect($idsB)->toBe([$warehouseB->id]);
    expect($responseA->json('data.0.stocks.0.quantity'))->toBe(11);
    expect($responseB->json('data.0.stocks.0.quantity'))->toBe(99);
});

test('filtering warehouse outside user scope returns 403', function () {
    $warehouseA = makeWarehouse('JKT-01');
    $warehouseB = makeWarehouse('SBY-01');
    $user = makeUserWithWarehouses(User::ROLE_MANAGER, [$warehouseA]);

    Sanctum::actingAs($user);

    $this->getJson('/api/products?warehouse_id='.$warehouseB->id)
        ->assertStatus(403)
        ->assertJson(['message' => 'Anda tidak memiliki akses ke gudang tersebut.']);
});

test('different per_page and filters produce different cache entries', function () {
    $warehouse = makeWarehouse('JKT-01');
    $categoryA = makeCategory('Electronics');
    $categoryB = makeCategory('Packaging');
    $productA = makeProduct($categoryA, 'SKU-001', 'Alpha');
    $productB = makeProduct($categoryB, 'SKU-002', 'Beta');
    Stock::query()->create(['product_id' => $productA->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10]);
    Stock::query()->create(['product_id' => $productB->id, 'warehouse_id' => $warehouse->id, 'quantity' => 20]);
    $user = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($user);

    $perPageOne = $this->getJson('/api/products?per_page=1&page=1');
    $perPageTwo = $this->getJson('/api/products?per_page=2&page=1');
    $categoryFiltered = $this->getJson('/api/products?per_page=10&category_id='.$categoryB->id);

    $perPageOne->assertOk()->assertHeader('X-Cache', 'MISS');
    $perPageTwo->assertOk()->assertHeader('X-Cache', 'MISS');
    $categoryFiltered->assertOk()->assertHeader('X-Cache', 'MISS');

    expect($perPageOne->json('data'))->toHaveCount(1);
    expect($perPageTwo->json('data'))->toHaveCount(2);
    expect($categoryFiltered->json('data'))->toHaveCount(1);
    expect($categoryFiltered->json('data.0.sku'))->toBe('SKU-002');
});

test('product list falls back to database when cache store fails', function () {
    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    Stock::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 7]);
    $user = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    Sanctum::actingAs($user);

    Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache down'));
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache down'));

    $response = $this->getJson('/api/products');

    $response->assertOk();
    $response->assertHeader('X-Cache', 'MISS');
    expect($response->json('data.0.sku'))->toBe('SKU-001');
});
