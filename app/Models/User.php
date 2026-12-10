<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_STAFF = 'staff';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_PURCHASING = 'purchasing';

    public const ROLE_AUDITOR = 'auditor';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'user_warehouse');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'created_by');
    }

    /**
     * Single source of truth untuk scope gudang aktif milik user (BE-03).
     *
     * @return array<int>
     */
    public function activeWarehouseIds(): array
    {
        return $this->warehouses()
            ->where('warehouses.is_active', true)
            ->pluck('warehouses.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessWarehouse(int $warehouseId): bool
    {
        return in_array($warehouseId, $this->activeWarehouseIds(), true);
    }

    public function isAuditor(): bool
    {
        return $this->role === self::ROLE_AUDITOR;
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }
}
