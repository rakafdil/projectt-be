<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockMovementService
{
    public function __construct(
        private readonly StockCacheService $stockCache
    ) {}

    /**
     * BE-08: Barang masuk (in) menambah stok di satu gudang.
     */
    public function recordIn(
        User $user,
        int $productId,
        int $warehouseId,
        int $qty,
        ?string $note = null
    ): StockMovement {
        $this->authorizeRoles($user, [User::ROLE_STAFF, User::ROLE_MANAGER]);
        $this->authorizeWarehouse($user, $warehouseId);
        $this->ensurePositiveQuantity($qty);
        $this->ensureActiveProductAndWarehouse($productId, [$warehouseId]);

        return DB::transaction(function () use ($user, $productId, $warehouseId, $qty, $note) {
            $stock = $this->lockOrCreateStock($productId, $warehouseId);
            $stock->increment('quantity', $qty);

            $movement = StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'type' => StockMovement::TYPE_IN,
                'quantity' => $qty, // positif (+qty)
                'note' => $note,
                'created_by' => $user->id,
            ]);

            DB::afterCommit(function () use ($warehouseId) {
                $this->stockCache->bumpVersions([$warehouseId]);
            });

            return $movement;
        });
    }

    /**
     * BE-09: Barang keluar (out) mengurangi stok dengan row-level lock agar tidak negatif.
     */
    public function recordOut(
        User $user,
        int $productId,
        int $warehouseId,
        int $qty,
        ?string $note = null
    ): StockMovement {
        $this->authorizeRoles($user, [User::ROLE_STAFF, User::ROLE_MANAGER]);
        $this->authorizeWarehouse($user, $warehouseId);
        $this->ensurePositiveQuantity($qty);
        $this->ensureActiveProductAndWarehouse($productId, [$warehouseId]);

        return DB::transaction(function () use ($user, $productId, $warehouseId, $qty, $note) {
            // Kunci baris stok di dalam transaksi agar request paralel menunggu giliran
            $stock = Stock::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();

            $available = $stock?->quantity ?? 0;

            if ($available < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => ["Stok tidak mencukupi. Tersedia: {$available}, diminta: {$qty}."],
                ]);
            }

            $stock->decrement('quantity', $qty);

            $movement = StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'type' => StockMovement::TYPE_OUT,
                'quantity' => -$qty, // negatif (-qty) agar selaras dengan delta saldo
                'note' => $note,
                'created_by' => $user->id,
            ]);

            DB::afterCommit(function () use ($warehouseId) {
                $this->stockCache->bumpVersions([$warehouseId]);
            });

            return $movement;
        });
    }

    /**
     * BE-10: Transfer stok antar dua gudang dalam satu transaksi atomik & bebas deadlock.
     *
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function recordTransfer(
        User $user,
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $qty,
        ?string $note = null
    ): array {
        // Sesuai User Story #3: hanya Manager yang dapat melakukan transfer antar gudang
        $this->authorizeRoles($user, [User::ROLE_MANAGER]);

        if ($fromWarehouseId === $toWarehouseId) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => ['Gudang tujuan harus berbeda dari gudang asal.'],
            ]);
        }

        // User wajib memiliki akses ke kedua gudang
        $this->authorizeWarehouse($user, $fromWarehouseId);
        $this->authorizeWarehouse($user, $toWarehouseId);
        $this->ensurePositiveQuantity($qty);
        $this->ensureActiveProductAndWarehouse($productId, [$fromWarehouseId, $toWarehouseId]);

        return DB::transaction(function () use ($user, $productId, $fromWarehouseId, $toWarehouseId, $qty, $note) {
            // Kunci baris stok berdasarkan urutan warehouse_id MENAIK untuk mencegah deadlock
            $firstWarehouseId = min($fromWarehouseId, $toWarehouseId);
            $secondWarehouseId = max($fromWarehouseId, $toWarehouseId);

            $firstStock = Stock::where('product_id', $productId)
                ->where('warehouse_id', $firstWarehouseId)
                ->lockForUpdate()
                ->first();

            $secondStock = Stock::where('product_id', $productId)
                ->where('warehouse_id', $secondWarehouseId)
                ->lockForUpdate()
                ->first();

            $fromStock = $fromWarehouseId === $firstWarehouseId ? $firstStock : $secondStock;
            $toStock = $toWarehouseId === $firstWarehouseId ? $firstStock : $secondStock;

            $available = $fromStock?->quantity ?? 0;

            if ($available < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => ["Stok gudang asal tidak mencukupi. Tersedia: {$available}, diminta: {$qty}."],
                ]);
            }

            if (!$toStock) {
                $toStock = $this->lockOrCreateStock($productId, $toWarehouseId);
            }

            $fromStock->decrement('quantity', $qty);
            $toStock->increment('quantity', $qty);

            // Catat sepasang movement append-only: keluar dari asal (-qty) & masuk ke tujuan (+qty)
            $outMovement = StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $fromWarehouseId,
                'type' => StockMovement::TYPE_TRANSFER,
                'quantity' => -$qty,
                'note' => $note,
                'created_by' => $user->id,
            ]);

            $inMovement = StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $toWarehouseId,
                'type' => StockMovement::TYPE_TRANSFER,
                'quantity' => $qty,
                'note' => $note,
                'created_by' => $user->id,
            ]);

            // Bump versi kedua gudang setelah transaksi benar-benar commit
            DB::afterCommit(function () use ($fromWarehouseId, $toWarehouseId) {
                $this->stockCache->bumpVersions([$fromWarehouseId, $toWarehouseId]);
            });

            return [
                'out' => $outMovement,
                'in' => $inMovement,
            ];
        });
    }

    /**
     * BE-11: Koreksi stok (adjust) menggunakan selisih delta (+/-) dengan note wajib.
     */
    public function recordAdjust(
        User $user,
        int $productId,
        int $warehouseId,
        int $delta,
        string $note
    ): StockMovement {
        $this->authorizeRoles($user, [User::ROLE_MANAGER]);
        $this->authorizeWarehouse($user, $warehouseId);

        if ($delta === 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Nilai penyesuaian (delta) tidak boleh nol.'],
            ]);
        }

        if (trim($note) === '') {
            throw ValidationException::withMessages([
                'note' => ['Catatan (note) wajib diisi untuk koreksi stok.'],
            ]);
        }

        $this->ensureActiveProductAndWarehouse($productId, [$warehouseId]);

        return DB::transaction(function () use ($user, $productId, $warehouseId, $delta, $note) {
            $stock = Stock::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();

            $currentQty = $stock?->quantity ?? 0;
            $newQty = $currentQty + $delta;

            if ($newQty < 0) {
                throw ValidationException::withMessages([
                    'quantity' => ["Hasil koreksi stok tidak boleh negatif (saat ini: {$currentQty}, perubahan: {$delta})."],
                ]);
            }

            if (!$stock) {
                $stock = $this->lockOrCreateStock($productId, $warehouseId);
            }

            $stock->update(['quantity' => $newQty]);

            $movement = StockMovement::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'type' => StockMovement::TYPE_ADJUST,
                'quantity' => $delta,
                'note' => trim($note),
                'created_by' => $user->id,
            ]);

            DB::afterCommit(function () use ($warehouseId) {
                $this->stockCache->bumpVersions([$warehouseId]);
            });

            return $movement;
        });
    }

    /**
     * Ambil dan kunci baris stok, atau buat baris baru secara aman jika belum ada.
     */
    private function lockOrCreateStock(int $productId, int $warehouseId): Stock
    {
        $stock = Stock::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            return $stock;
        }

        try {
            return Stock::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'quantity' => 0,
            ]);
        } catch (QueryException) {
            // Jika transaksi paralel lain baru saja membuat baris yang sama, ambil & kunci baris tersebut
            return Stock::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->firstOrFail();
        }
    }

    private function authorizeRoles(User $user, array $allowedRoles): void
    {
        if (!in_array($user->role, $allowedRoles, true)) {
            throw new AuthorizationException('Role Anda tidak diizinkan melakukan aksi ini.');
        }
    }

    private function authorizeWarehouse(User $user, int $warehouseId): void
    {
        if (!$user->canAccessWarehouse($warehouseId)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke gudang tersebut.');
        }
    }

    private function ensurePositiveQuantity(int $qty): void
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Kuantitas harus lebih besar dari 0.'],
            ]);
        }
    }

    private function ensureActiveProductAndWarehouse(int $productId, array $warehouseIds): void
    {
        $productActive = Product::where('id', $productId)->where('is_active', true)->exists();
        if (!$productActive) {
            throw ValidationException::withMessages([
                'product_id' => ['Produk tidak ditemukan atau sudah tidak aktif.'],
            ]);
        }

        $activeWarehousesCount = Warehouse::whereIn('id', $warehouseIds)
            ->where('is_active', true)
            ->count();

        if ($activeWarehousesCount !== count(array_unique($warehouseIds))) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Gudang tidak ditemukan atau sudah tidak aktif.'],
            ]);
        }
    }
}
