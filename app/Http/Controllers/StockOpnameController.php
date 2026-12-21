<?php

namespace App\Http\Controllers;

use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Warehouse;
use App\Services\StockOpnameService;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Stock opname: lembar hitung fisik dan posting selisih. */
class StockOpnameController extends Controller
{
    public function __construct(private StockOpnameService $service) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Opnames/Index', [
            'opnames' => StockOpname::query()
                ->with('warehouse:id,code,name', 'creator:id,name', 'poster:id,name')
                ->withCount(['items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_quantity')])
                ->orderByDesc('id')
                ->paginate(15)
                ->through(fn (StockOpname $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'warehouse' => $o->warehouse->name,
                    'status' => $o->status->value,
                    'status_label' => $o->status->label(),
                    'items_count' => (int) $o->items_count,
                    'counted_count' => (int) $o->counted_count,
                    'creator' => $o->creator->name,
                    'poster' => $o->poster?->name,
                    'created_at' => $o->created_at->toIso8601String(),
                    'posted_at' => $o->posted_at?->toIso8601String(),
                ]),
            'warehouses' => Options::warehouses(),
            'categories' => Options::categories(),
            'canCreate' => $request->user()->can('create', StockOpname::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', StockOpname::class);
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['warehouse_id' => 'gudang', 'category_id' => 'kategori']);

        $opname = $this->service->start(Warehouse::query()->findOrFail($data['warehouse_id']), $data['category_id'] ?? null, $data['notes'] ?? null, $request->user());

        return to_route('opnames.show', $opname)->with('success', "{$opname->number} dibuat. Silakan isi hasil hitung fisik.");
    }

    public function show(Request $request, StockOpname $opname): Response
    {
        $opname->load('warehouse:id,code,name', 'creator:id,name', 'poster:id,name', 'items.product:id,sku,name,unit,avg_cost');
        $user = $request->user();

        $items = $opname->items->sortBy('product.name')->values()->map(fn (StockOpnameItem $i) => [
            'id' => $i->id,
            'product' => $i->product->only('id', 'sku', 'name', 'unit'),
            'system_quantity' => $i->system_quantity,
            'counted_quantity' => $i->counted_quantity,
            'difference' => $i->difference(),
            'difference_value' => $i->difference() === null ? null : round($i->difference() * (float) $i->product->avg_cost, 2),
        ]);

        return Inertia::render('Opnames/Show', [
            'opname' => [
                ...$opname->only('id', 'number', 'notes'),
                'status' => $opname->status->value,
                'status_label' => $opname->status->label(),
                'warehouse' => $opname->warehouse->only('code', 'name'),
                'creator' => $opname->creator->name,
                'poster' => $opname->poster?->name,
                'created_at' => $opname->created_at->toIso8601String(),
                'submitted_at' => $opname->submitted_at?->toIso8601String(),
                'posted_at' => $opname->posted_at?->toIso8601String(),
                'items' => $items,
            ],
            'can' => [
                'count' => $user->can('count', $opname),
                'post' => $user->can('post', $opname),
                'cancel' => $user->can('cancel', $opname),
            ],
        ]);
    }

    /** Simpan hasil hitung. Bila `and_submit` = true, langsung dikirim untuk diposting. */
    public function updateCounts(Request $request, StockOpname $opname): RedirectResponse
    {
        Gate::authorize('count', $opname);
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], [], ['counts.*' => 'jumlah fisik']);

        $this->service->saveCounts($opname, $data['counts']);

        if ($request->boolean('and_submit')) {
            $this->service->submit($opname->refresh());

            return back()->with('success', 'Hasil hitung dikirim ke manajer untuk diposting.');
        }

        return back()->with('success', 'Hasil hitung disimpan.');
    }

    public function reopen(StockOpname $opname): RedirectResponse
    {
        Gate::authorize('post', $opname);
        $this->service->reopen($opname);

        return back()->with('success', 'Dikembalikan untuk dihitung ulang.');
    }

    public function post(Request $request, StockOpname $opname): RedirectResponse
    {
        Gate::authorize('post', $opname);
        $adjusted = $this->service->post($opname, $request->user());

        return back()->with('success', $adjusted > 0 ? "Diposting. {$adjusted} barang disesuaikan." : 'Diposting. Tidak ada selisih.');
    }

    public function cancel(StockOpname $opname): RedirectResponse
    {
        Gate::authorize('cancel', $opname);
        $this->service->cancel($opname);

        return back()->with('success', 'Stock opname dibatalkan.');
    }
}
