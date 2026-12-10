<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LowStockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('stock.max_per_page')],
        ]);

        $allowedWarehouseIds = $request->user()->activeWarehouseIds();

        if (! empty($validated['warehouse_id']) && ! in_array((int) $validated['warehouse_id'], $allowedWarehouseIds, true)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke gudang tersebut.',
            ], 403);
        }

        $targetWarehouses = ! empty($validated['warehouse_id'])
            ? [(int) $validated['warehouse_id']]
            : $allowedWarehouseIds;

        $perPage = (int) ($validated['per_page'] ?? 15);

        $lowStocks = Stock::query()
            ->select([
                'stocks.id',
                'stocks.product_id',
                'stocks.warehouse_id',
                'stocks.quantity',
                'products.sku',
                'products.name as product_name',
                'products.unit',
                'products.reorder_level',
                'warehouses.name as warehouse_name',
                'warehouses.code as warehouse_code',
            ])
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->whereIn('stocks.warehouse_id', $targetWarehouses)
            ->where('products.is_active', true)
            ->whereColumn('stocks.quantity', '<', 'products.reorder_level')
            ->orderByRaw('(products.reorder_level - stocks.quantity) DESC')
            ->paginate($perPage);

        return response()->json($lowStocks);
    }
}
