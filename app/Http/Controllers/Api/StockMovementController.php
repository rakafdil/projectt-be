<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockMovementController extends Controller
{
    public function __construct(
        private readonly StockMovementService $movementService
    ) {}

    public function storeIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $movement = $this->movementService->recordIn(
            user: $request->user(),
            productId: (int) $data['product_id'],
            warehouseId: (int) $data['warehouse_id'],
            qty: (int) $data['quantity'],
            note: $data['note'] ?? null
        );

        return response()->json(['data' => $movement], 201);
    }

    public function storeOut(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $movement = $this->movementService->recordOut(
            user: $request->user(),
            productId: (int) $data['product_id'],
            warehouseId: (int) $data['warehouse_id'],
            qty: (int) $data['quantity'],
            note: $data['note'] ?? null
        );

        return response()->json(['data' => $movement], 201);
    }

    public function storeTransfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'from_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'integer', 'exists:warehouses,id', 'different:from_warehouse_id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $movements = $this->movementService->recordTransfer(
            user: $request->user(),
            productId: (int) $data['product_id'],
            fromWarehouseId: (int) $data['from_warehouse_id'],
            toWarehouseId: (int) $data['to_warehouse_id'],
            qty: (int) $data['quantity'],
            note: $data['note'] ?? null
        );

        return response()->json(['data' => $movements], 201);
    }

    public function storeAdjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'not_in:0'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        $movement = $this->movementService->recordAdjust(
            user: $request->user(),
            productId: (int) $data['product_id'],
            warehouseId: (int) $data['warehouse_id'],
            delta: (int) $data['quantity'],
            note: $data['note']
        );

        return response()->json(['data' => $movement], 201);
    }
}