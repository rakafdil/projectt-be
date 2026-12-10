<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public const TYPE_IN = 'in';
    public const TYPE_OUT = 'out';
    public const TYPE_TRANSFER = 'transfer';
    public const TYPE_ADJUST = 'adjust';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'type',
        'quantity',
        'note',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Menjamin tabel stock_movements bersifat append-only (BE-11).
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('StockMovement bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('StockMovement bersifat append-only dan tidak dapat dihapus.');
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
