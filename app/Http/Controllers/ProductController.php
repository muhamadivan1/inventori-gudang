<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    /** Daftar barang beserta stok per gudang. */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'category' => $request->integer('category') ?: null,
            'status' => $request->string('status')->toString() ?: 'active', // active | low | inactive | all
        ];

        $products = Product::query()
            ->select('products.*')
            ->withTotalStock()
            ->with(['category:id,name', 'stocks:id,product_id,warehouse_id,quantity'])
            ->search($filters['q'])
            ->when($filters['category'], fn ($q, $c) => $q->where('category_id', $c))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($filters['status'] === 'low', fn ($q) => $q->lowStock())
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'unit' => $p->unit,
                'category' => $p->category->name,
                'min_stock' => $p->min_stock,
                'avg_cost' => (float) $p->avg_cost,
                'total_stock' => (int) $p->total_stock,
                'is_low' => $p->min_stock > 0 && $p->total_stock <= $p->min_stock,
                'is_active' => $p->is_active,
                'stocks' => $p->stocks->pluck('quantity', 'warehouse_id'),
            ]);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => $filters,
            'warehouses' => Options::warehouses(),
            'categories' => Options::categories(),
            'canManage' => $request->user()->can('manage-master-data'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Products/Form', $this->formOptions() + ['product' => null]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Product::create($request->validated());

        return to_route('products.show', $product)->with('success', "Barang {$product->sku} ditambahkan.");
    }

    /** Detail barang + kartu stok. */
    public function show(Request $request, Product $product): Response
    {
        $product->load('category:id,name', 'supplier:id,name');
        $warehouseId = $request->integer('warehouse') ?: null;

        $stocks = Warehouse::query()->orderBy('code')->get()->map(fn (Warehouse $w) => [
            'warehouse' => $w->only('id', 'code', 'name'),
            'quantity' => (int) $product->stocks()->where('warehouse_id', $w->id)->value('quantity'),
        ]);

        // Jumlah yang sudah dipesan tetapi belum datang (membantu memutuskan perlu pesan lagi atau tidak)
        $onOrder = (int) PurchaseOrderItem::query()
            ->where('product_id', $product->id)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value]))
            ->selectRaw('coalesce(sum(quantity - received_quantity), 0) as remaining')
            ->value('remaining');

        $movements = StockMovement::query()
            ->with('warehouse:id,code', 'user:id,name')
            ->where('product_id', $product->id)
            ->when($warehouseId, fn ($q, $w) => $q->where('warehouse_id', $w))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at->toIso8601String(),
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'warehouse' => $m->warehouse->code,
                'quantity' => $m->quantity,
                'unit_cost' => (float) $m->unit_cost,
                'balance_after' => $m->balance_after,
                'reference' => $m->reference,
                'user' => $m->user->name,
            ]);

        $total = $stocks->sum('quantity');

        return Inertia::render('Products/Show', [
            'product' => [
                ...$product->only('id', 'sku', 'name', 'unit', 'min_stock', 'reorder_qty', 'description', 'is_active'),
                'avg_cost' => (float) $product->avg_cost,
                'category' => $product->category->name,
                'supplier' => $product->supplier?->name,
                'total_stock' => $total,
                'stock_value' => round($total * (float) $product->avg_cost, 2),
                'on_order' => $onOrder,
                'is_low' => $product->min_stock > 0 && $total <= $product->min_stock,
                'suggested_qty' => $product->suggestedOrderQty($total),
            ],
            'stocks' => $stocks,
            'movements' => $movements,
            'warehouseFilter' => $warehouseId,
            'canManage' => $request->user()->can('manage-master-data'),
        ]);
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Products/Form', $this->formOptions() + [
            'product' => $product->only('id', 'sku', 'name', 'category_id', 'supplier_id', 'unit', 'min_stock', 'reorder_qty', 'description', 'is_active'),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return to_route('products.show', $product)->with('success', 'Data barang diperbarui.');
    }

    private function formOptions(): array
    {
        return [
            'categories' => Options::categories(),
            'suppliers' => Options::suppliers(),
            'units' => config('inventory.units'),
        ];
    }
}
