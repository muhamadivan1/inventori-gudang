<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Enums\OpnameStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\Role;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ringkasan untuk semua peran, ditambah "tugas saya" yang berbeda per peran.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'stats' => $this->stats(),
            'valueByWarehouse' => $this->valueByWarehouse(),
            'flow' => $this->dailyFlow(30),
            'lowStock' => $this->lowStock(8),
            'recentMovements' => $this->recentMovements(8),
            'tasks' => $this->tasksFor($user),
        ]);
    }

    private function stats(): array
    {
        $value = (float) DB::table('stocks')->join('products', 'products.id', '=', 'stocks.product_id')
            ->sum(DB::raw('stocks.quantity * products.avg_cost'));

        return [
            'inventory_value' => round($value, 2),
            'active_products' => Product::query()->where('is_active', true)->count(),
            'low_stock' => Product::query()->lowStock()->count(),
            'open_po' => PurchaseOrder::query()->whereIn('status', PurchaseOrderStatus::openValues())->count(),
            'open_po_value' => (float) PurchaseOrder::query()->whereIn('status', PurchaseOrderStatus::openValues())->sum('total'),
        ];
    }

    private function valueByWarehouse(): array
    {
        return Warehouse::query()->orderBy('code')->get()->map(fn (Warehouse $w) => [
            'code' => $w->code,
            'name' => $w->name,
            'value' => round((float) DB::table('stocks')->join('products', 'products.id', '=', 'stocks.product_id')
                ->where('stocks.warehouse_id', $w->id)->sum(DB::raw('stocks.quantity * products.avg_cost')), 2),
        ])->all();
    }

    /**
     * Nilai barang masuk (penerimaan) dan keluar (pengeluaran) per hari.
     * Transfer & penyesuaian tidak dihitung karena bukan arus barang dari/ke luar perusahaan.
     */
    private function dailyFlow(int $days): array
    {
        $from = today()->subDays($days - 1);
        $rows = StockMovement::query()
            ->where('created_at', '>=', $from)
            ->whereIn('type', [MovementType::Receipt->value, MovementType::Issue->value])
            ->selectRaw('date(created_at) as day, type, sum(abs(quantity) * unit_cost) as value')
            ->groupBy('day', 'type')
            ->get()
            ->groupBy('day');

        $labels = $in = $out = [];
        for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->toDateString();
            $labels[] = $key;
            $day = $rows->get($key, collect());
            $in[] = round((float) $day->firstWhere('type', MovementType::Receipt)?->value, 2);
            $out[] = round((float) $day->firstWhere('type', MovementType::Issue)?->value, 2);
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out];
    }

    private function lowStock(int $limit): array
    {
        return Product::query()
            ->select('products.*')
            ->withTotalStock()
            ->with('supplier:id,name')
            ->lowStock()
            ->orderByRaw('total_stock / greatest(min_stock, 1)') // paling kritis lebih dulu
            ->limit($limit)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'unit' => $p->unit,
                'total_stock' => (int) $p->total_stock,
                'min_stock' => $p->min_stock,
                'suggested_qty' => $p->suggestedOrderQty((int) $p->total_stock),
                'supplier' => $p->supplier?->name,
                'supplier_id' => $p->supplier_id,
            ])
            ->all();
    }

    private function recentMovements(int $limit): array
    {
        return StockMovement::query()
            ->with('product:id,name,unit', 'warehouse:id,code')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at->toIso8601String(),
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'product_id' => $m->product_id,
                'product' => $m->product->name,
                'unit' => $m->product->unit,
                'warehouse' => $m->warehouse->code,
                'quantity' => $m->quantity,
                'reference' => $m->reference,
            ])
            ->all();
    }

    /** Daftar pekerjaan yang menunggu pengguna ini, sesuai perannya. */
    private function tasksFor(User $user): array
    {
        $tasks = [];
        $poItem = fn (PurchaseOrder $po, string $hint) => [
            'kind' => 'po', 'id' => $po->id, 'title' => $po->number, 'subtitle' => "{$po->supplier->name} · {$hint}",
        ];

        if ($user->hasRole(Role::Admin)) {
            PurchaseOrder::query()->with('supplier:id,name')->where('status', PurchaseOrderStatus::Submitted)
                ->where('created_by', '!=', $user->id)->orderBy('submitted_at')->limit(5)->get()
                ->each(function ($po) use (&$tasks, $poItem) {
                    $tasks[] = $poItem($po, 'perlu disetujui');
                });
            StockOpname::query()->with('warehouse:id,name')->where('status', OpnameStatus::Submitted)->limit(5)->get()
                ->each(function ($o) use (&$tasks) {
                    $tasks[] = ['kind' => 'opname', 'id' => $o->id, 'title' => $o->number, 'subtitle' => "{$o->warehouse->name} · perlu diposting"];
                });
        }
        if ($user->hasRole(Role::Purchasing)) {
            PurchaseOrder::query()->with('supplier:id,name')->where('status', PurchaseOrderStatus::Draft)
                ->where('created_by', $user->id)->orderByDesc('id')->limit(5)->get()
                ->each(function ($po) use (&$tasks, $poItem) {
                    $tasks[] = $poItem($po, 'draf belum diajukan');
                });
        }
        if ($user->hasRole(Role::Warehouse, Role::Admin)) {
            PurchaseOrder::query()->with('supplier:id,name')
                ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
                ->orderBy('expected_date')->limit(5)->get()
                ->each(function ($po) use (&$tasks, $poItem) {
                    $tasks[] = $poItem($po, 'menunggu barang datang'.($po->isOverdue() ? ' (terlambat)' : ''));
                });
        }
        if ($user->hasRole(Role::Warehouse)) {
            StockOpname::query()->with('warehouse:id,name')->where('status', OpnameStatus::Counting)->limit(5)->get()
                ->each(function ($o) use (&$tasks) {
                    $tasks[] = ['kind' => 'opname', 'id' => $o->id, 'title' => $o->number, 'subtitle' => "{$o->warehouse->name} · sedang dihitung"];
                });
        }

        return $tasks;
    }
}
