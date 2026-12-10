<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class StockCacheService
{
    private const VERSION_PREFIX = 'stock:ver:';
    private const LIST_PREFIX = 'stock:list:';

    /**
     * Ambil versi cache saat ini untuk satu gudang.
     * Tanpa TTL pendek agar versi tidak ter-reset ke 1 saat key lama masih hidup.
     */
    public function getVersion(int $warehouseId): int
    {
        $key = self::VERSION_PREFIX . $warehouseId;

        // Cache::add bersifat atomik: hanya set ke 1 jika key belum ada
        Cache::add($key, 1);

        return (int) Cache::get($key, 1);
    }

    /**
     * Naikkan versi secara atomik untuk gudang yang terdampak movement.
     * Aman dipanggil meski cache store sedang mati (tidak menggagalkan transaksi DB).
     */
    public function bumpVersions(array $warehouseIds): void
    {
        $uniqueIds = array_unique(array_map('intval', $warehouseIds));

        foreach ($uniqueIds as $warehouseId) {
            try {
                $key = self::VERSION_PREFIX . $warehouseId;
                Cache::add($key, 1);
                Cache::increment($key);
            } catch (Throwable $e) {
                Log::warning('Gagal melakukan bump versi cache stok', [
                    'warehouse_id' => $warehouseId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Bentuk cache key yang ter-normalisasi dan terisolasi per scope gudang user.
     */
    public function buildListKey(
        array $scopedWarehouseIds,
        array $filters,
        int $page,
        int $perPage
    ): string {
        // 1. Urutkan ID gudang dalam scope user agar urutan berbeda menghasilkan key sama
        $sortedWarehouses = array_unique(array_map('intval', $scopedWarehouseIds));
        sort($sortedWarehouses);

        // 2. Sertakan versi masing-masing gudang di dalam payload key
        $warehouseVersions = [];
        foreach ($sortedWarehouses as $id) {
            $warehouseVersions[$id] = $this->getVersion($id);
        }

        // 3. Normalisasi filter (buang nilai kosong, urutkan key array)
        $normalizedFilters = array_filter([
            'category_id' => isset($filters['category_id']) ? (int) $filters['category_id'] : null,
            'warehouse_id' => isset($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null,
            'search' => isset($filters['search']) ? trim((string) $filters['search']) : null,
        ], fn ($value) => $value !== null && $value !== '');

        ksort($normalizedFilters);

        $payload = [
            'scope_versions' => $warehouseVersions,
            'filters' => $normalizedFilters,
            'page' => $page,
            'per_page' => $perPage,
        ];

        return self::LIST_PREFIX . sha1(json_encode($payload));
    }

    /**
     * Eksekusi read-through cache dengan TTL dari config dan fallback otomatis ke DB.
     *
     * @return array{data: mixed, status: string}
     */
    public function rememberProductList(
        array $scopedWarehouseIds,
        array $filters,
        int $page,
        int $perPage,
        callable $dbQueryCallback
    ): array {
        $ttl = config('stock.cache_ttl');

        try {
            $cacheKey = $this->buildListKey($scopedWarehouseIds, $filters, $page, $perPage);

            // Cek eksistensi lebih dulu untuk menentukan header X-Cache secara akurat
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return [
                    'data' => $cached,
                    'status' => 'HIT',
                ];
            }

            // Cache MISS: jalankan query DB lalu simpan dengan TTL dari config
            $freshData = $dbQueryCallback();
            Cache::put($cacheKey, $freshData, $ttl);

            return [
                'data' => $freshData,
                'status' => 'MISS',
            ];
        } catch (Throwable $e) {
            // Fallback ke database jika Redis/cache store error (tidak boleh 500)
            Log::error('Cache store gagal diakses, fallback ke database', [
                'error' => $e->getMessage(),
            ]);

            return [
                'data' => $dbQueryCallback(),
                'status' => 'MISS',
            ];
        }
    }
}