<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_opname_id', 'product_id', 'system_quantity', 'counted_quantity'];

    protected function casts(): array
    {
        return ['system_quantity' => 'integer', 'counted_quantity' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Selisih hitung fisik terhadap sistem (null bila belum dihitung). */
    public function difference(): ?int
    {
        return $this->counted_quantity === null ? null : $this->counted_quantity - $this->system_quantity;
    }
}
