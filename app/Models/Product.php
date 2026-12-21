<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Barang yang disimpan di gudang.
 *
 * Stok TIDAK disimpan di tabel ini, melainkan di `stocks` per gudang.
 * Gunakan scope withTotalStock() untuk mendapatkan kolom `total_stock`.
 *
 * @property string $avg_cost
 */
class Product extends Model
{
    use HasFactory;

    protected $fillable = ['sku', 'name', 'category_id', 'supplier_id', 'unit', 'min_stock', 'reorder_qty', 'description', 'is_active'];

    protected function casts(): array
    {
        return [
            'avg_cost' => 'decimal:2',
            'min_stock' => 'integer',
            'reorder_qty' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** Subquery jumlah stok di semua gudang (dipakai ulang di beberapa scope). */
    public static function totalStockSql(): string
    {
        return '(select coalesce(sum(s.quantity), 0) from stocks s where s.product_id = products.id)';
    }

    /** Tambahkan kolom total_stock (jumlah semua gudang). */
    public function scopeWithTotalStock(Builder $query): Builder
    {
        return $query->addSelect(DB::raw(self::totalStockSql().' as total_stock'));
    }

    /** Barang yang stoknya sudah di bawah/sama dengan titik pesan ulang. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->whereRaw(self::totalStockSql().' <= products.min_stock');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn ($q) => $q->where(fn ($w) => $w
            ->where('products.name', 'like', "%{$term}%")
            ->orWhere('products.sku', 'like', "%{$term}%")));
    }

    /** Total stok produk ini di semua gudang. */
    public function totalStock(): int
    {
        return (int) $this->stocks()->sum('quantity');
    }

    /**
     * Saran jumlah pesan: minimal reorder_qty, dan cukup untuk
     * mengembalikan stok ke dua kali titik pesan ulang.
     */
    public function suggestedOrderQty(int $currentStock): int
    {
        return max($this->reorder_qty, $this->min_stock * 2 - $currentStock, 1);
    }
}
