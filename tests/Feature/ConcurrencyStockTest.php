<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

test('concurrent shipments cannot make stock negative (requires real DB locking)', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('Concurrency lock test requires a non-sqlite DB (e.g. Postgres/Neon).');
    }

    $warehouse = makeWarehouse('JKT-01');
    $category = makeCategory();
    $product = makeProduct($category);
    seedStock($product, $warehouse, 10);

    $userA = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);
    $userB = makeUserWithWarehouses(User::ROLE_STAFF, [$warehouse]);

    // Simulate two competing requests sequentially at app level; true parallel race
    // should be verified against Postgres/Neon with parallel processes.
    Sanctum::actingAs($userA);
    $first = $this->postJson('/api/movements/out', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 8,
    ]);

    Sanctum::actingAs($userB);
    $second = $this->postJson('/api/movements/out', [
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 8,
    ]);

    $first->assertCreated();
    $second->assertStatus(422);

    $stock = DB::table('stocks')
        ->where('product_id', $product->id)
        ->where('warehouse_id', $warehouse->id)
        ->value('quantity');

    expect((int) $stock)->toBe(2);
})->group('concurrency');
