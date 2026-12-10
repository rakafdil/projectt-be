<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function runParallelMovementWorker(string $phpScript): Process
{
    $process = new Process(
        [PHP_BINARY, '-r', $phpScript],
        base_path(),
        [
            'DB_CONNECTION' => config('database.default'),
        ]
    );
    $process->setTimeout(30);
    $process->start();

    return $process;
}

test('parallel shipments exceeding stock allow at most one winner and never go negative', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('Parallel DB lock test requires a non-sqlite DB (e.g. Postgres/Neon).');
    }

    $suffix = Str::lower(Str::random(8));
    $warehouse = Warehouse::query()->create([
        'name' => "Conc Warehouse {$suffix}",
        'code' => "CW-{$suffix}",
        'is_active' => true,
    ]);
    $category = Category::query()->create(['name' => "Conc Cat {$suffix}"]);
    $product = Product::query()->create([
        'sku' => "CONC-SKU-{$suffix}",
        'name' => "Conc Product {$suffix}",
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 5,
        'is_active' => true,
    ]);
    Stock::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 10,
    ]);

    $userA = User::factory()->create(['role' => User::ROLE_STAFF]);
    $userB = User::factory()->create(['role' => User::ROLE_STAFF]);
    $userA->warehouses()->attach([$warehouse->id]);
    $userB->warehouses()->attach([$warehouse->id]);

    try {
        $startAt = microtime(true) + 0.5;

        $buildWorkerScript = function (int $userId) use ($product, $warehouse, $startAt): string {
            return <<<PHP
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$waitUs = (int) (({$startAt} - microtime(true)) * 1000000);
if (\$waitUs > 0) { usleep(\$waitUs); }
try {
    \$user = App\Models\User::findOrFail({$userId});
    app(App\Services\StockMovementService::class)->recordOut(\$user, {$product->id}, {$warehouse->id}, 8, 'parallel-out');
    echo 'OK';
    exit(0);
} catch (Illuminate\Validation\ValidationException \$e) {
    echo 'REJECTED';
    exit(2);
}
PHP;
        };

        $procA = runParallelMovementWorker($buildWorkerScript($userA->id));
        $procB = runParallelMovementWorker($buildWorkerScript($userB->id));

        $procA->wait();
        $procB->wait();

        $results = [trim($procA->getOutput()), trim($procB->getOutput())];
        sort($results);

        expect($results)->toBe(['OK', 'REJECTED']);

        $finalQty = (int) Stock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity');

        expect($finalQty)->toBe(2);

        $movementCount = StockMovement::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->count();

        expect($movementCount)->toBe(1);
    } finally {
        StockMovement::query()->where('product_id', $product->id)->delete();
        Stock::query()->where('product_id', $product->id)->delete();
        DB::table('user_warehouse')->whereIn('user_id', [$userA->id, $userB->id])->delete();
        User::query()->whereIn('id', [$userA->id, $userB->id])->delete();
        $product->delete();
        $category->delete();
        $warehouse->delete();
    }
})->group('concurrency');

test('parallel opposite-direction transfers do not deadlock and preserve total stock', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('Parallel deadlock test requires a non-sqlite DB (e.g. Postgres/Neon).');
    }

    $suffix = Str::lower(Str::random(8));
    $warehouseA = Warehouse::query()->create([
        'name' => "Conc A {$suffix}",
        'code' => "CA-{$suffix}",
        'is_active' => true,
    ]);
    $warehouseB = Warehouse::query()->create([
        'name' => "Conc B {$suffix}",
        'code' => "CB-{$suffix}",
        'is_active' => true,
    ]);
    $category = Category::query()->create(['name' => "Conc Cat {$suffix}"]);
    $product = Product::query()->create([
        'sku' => "CONC-TRF-{$suffix}",
        'name' => "Conc Transfer Product {$suffix}",
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 5,
        'is_active' => true,
    ]);
    Stock::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouseA->id, 'quantity' => 50]);
    Stock::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouseB->id, 'quantity' => 50]);

    $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
    $manager->warehouses()->attach([$warehouseA->id, $warehouseB->id]);

    try {
        $startAt = microtime(true) + 0.5;

        $buildTransferScript = function (int $fromId, int $toId, int $qty) use ($manager, $product, $startAt): string {
            return <<<PHP
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$waitUs = (int) (({$startAt} - microtime(true)) * 1000000);
if (\$waitUs > 0) { usleep(\$waitUs); }
\$user = App\Models\User::findOrFail({$manager->id});
app(App\Services\StockMovementService::class)->recordTransfer(\$user, {$product->id}, {$fromId}, {$toId}, {$qty}, 'parallel-transfer');
echo 'OK';
PHP;
        };

        $procAB = runParallelMovementWorker($buildTransferScript($warehouseA->id, $warehouseB->id, 10));
        $procBA = runParallelMovementWorker($buildTransferScript($warehouseB->id, $warehouseA->id, 15));

        $procAB->wait();
        $procBA->wait();

        expect($procAB->getExitCode())->toBe(0, $procAB->getErrorOutput());
        expect($procBA->getExitCode())->toBe(0, $procBA->getErrorOutput());
        expect(trim($procAB->getOutput()))->toBe('OK');
        expect(trim($procBA->getOutput()))->toBe('OK');

        $qtyA = (int) Stock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouseA->id)->value('quantity');
        $qtyB = (int) Stock::query()->where('product_id', $product->id)->where('warehouse_id', $warehouseB->id)->value('quantity');

        expect($qtyA)->toBe(55);
        expect($qtyB)->toBe(45);
        expect($qtyA + $qtyB)->toBe(100);
    } finally {
        StockMovement::query()->where('product_id', $product->id)->delete();
        Stock::query()->where('product_id', $product->id)->delete();
        DB::table('user_warehouse')->where('user_id', $manager->id)->delete();
        $manager->delete();
        $product->delete();
        $category->delete();
        $warehouseA->delete();
        $warehouseB->delete();
    }
})->group('concurrency');
