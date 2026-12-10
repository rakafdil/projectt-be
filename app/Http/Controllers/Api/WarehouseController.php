<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $warehouses = $request->user()
            ->warehouses()
            ->where('is_active', true)
            ->select(['warehouses.id', 'warehouses.name', 'warehouses.code', 'warehouses.is_active'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $warehouses]);
    }
}
