<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StockCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductStockController extends Controller
{
    public function __construct(
        private readonly StockCacheService $stockCache
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . config('stock.max_per_page')],
        ]);

        $user = $request->user();

        // Single source of truth untuk scope gudang user (BE-03)
        $allowedWarehouseIds = $user->warehouses()
            ->where('warehouses.is_active', true)
            ->pluck('warehouses.id')
            ->all();

        // Jika user memfilter warehouse di luar scope-nya, tolak (403)
        if (!empty($validated['warehouse_id']) && !in_array((int) $validated['warehouse_id'], $allowedWarehouseIds, true)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke gudang tersebut.',
            ], 403);
        }

        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 15);

        $result = $this->stockCache->rememberProductList(
            scopedWarehouseIds: $allowedWarehouseIds,
            filters: $validated,
            page: $page,
            perPage: $perPage,
            dbQueryCallback: function () use ($allowedWarehouseIds, $validated, $perPage) {
                $targetWarehouses = !empty($validated['warehouse_id'])
                    ? [(int) $validated['warehouse_id']]
                    : $allowedWarehouseIds;

                return Product::query()
                    ->where('is_active', true)
                    ->when($validated['category_id'] ?? null, fn ($q, $catId) => $q->where('category_id', $catId))
                    ->when($validated['search'] ?? null, fn ($q, $s) => $q->where(function ($sub) use ($s) {
                        $sub->where('name', 'like', "%{$s}%")
                            ->orWhere('sku', 'like', "%{$s}%");
                    }))
                    // Hanya muat stok dari gudang yang diizinkan untuk user ini
                    ->with(['stocks' => fn ($q) => $q->whereIn('warehouse_id', $targetWarehouses)])
                    ->orderBy('name')
                    ->paginate($perPage)
                    ->toArray(); // Serialisasi ke array agar HIT dan MISS identik
            }
        );

        return response()
            ->json($result['data'])
            ->header('X-Cache', $result['status']);
    }
}