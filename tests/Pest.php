<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function makeWarehouse(string $code, bool $active = true): Warehouse
{
    return Warehouse::query()->create([
        'name' => "Warehouse {$code}",
        'code' => $code,
        'is_active' => $active,
    ]);
}

function makeCategory(string $name = 'Electronics'): Category
{
    return Category::query()->create(['name' => $name]);
}

function makeProduct(Category $category, string $sku = 'SKU-001', string $name = 'Produk A'): Product
{
    return Product::query()->create([
        'sku' => $sku,
        'name' => $name,
        'category_id' => $category->id,
        'unit' => 'pcs',
        'reorder_level' => 10,
        'is_active' => true,
    ]);
}

function makeUserWithWarehouses(string $role, array $warehouses): User
{
    $user = User::factory()->create(['role' => $role]);
    $user->warehouses()->attach(collect($warehouses)->pluck('id')->all());

    return $user;
}

function seedStock(Product $product, Warehouse $warehouse, int $qty): Stock
{
    return Stock::query()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => $qty,
    ]);
}
