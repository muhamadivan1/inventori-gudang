<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu baris kartu stok. Bersifat append-only: tidak pernah diubah atau dihapus,
 * koreksi dilakukan dengan pergerakan baru (misalnya penyesuaian opname).
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'warehouse_id', 'type', 'quantity', 'unit_cost', 'balance_after', 'reference', 'source_type', 'source_id', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'integer',
            'unit_cost' => 'decimal:2',
            'balance_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
