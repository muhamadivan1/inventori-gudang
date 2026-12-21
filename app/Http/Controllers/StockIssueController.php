<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockDocumentRequest;
use App\Models\StockIssue;
use App\Services\StockDocumentService;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pengeluaran barang (Bukti Keluar Barang / BKB). */
class StockIssueController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();
        $warehouse = $request->integer('warehouse') ?: null;

        return Inertia::render('Issues/Index', [
            'issues' => StockIssue::query()
                ->with('warehouse:id,code', 'user:id,name')
                ->withCount('items')
                ->withSum('items as total_quantity', 'quantity')
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('recipient', 'like', "%{$q}%")))
                ->when($warehouse, fn ($query, $w) => $query->where('warehouse_id', $w))
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (StockIssue $i) => [
                    'id' => $i->id,
                    'number' => $i->number,
                    'warehouse' => $i->warehouse->code,
                    'recipient' => $i->recipient,
                    'purpose' => $i->purpose,
                    'items_count' => (int) $i->items_count,
                    'total_quantity' => (int) $i->total_quantity,
                    'user' => $i->user->name,
                    'issued_at' => $i->issued_at->toIso8601String(),
                ]),
            'filters' => ['q' => $q, 'warehouse' => $warehouse],
            'warehouses' => Options::warehouses(),
            'canCreate' => $request->user()->can('move-stock'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Issues/Form', [
            'warehouses' => Options::warehouses(),
            'products' => Options::products(),
            'stock' => Options::stockMap(),
        ]);
    }

    public function store(StockDocumentRequest $request, StockDocumentService $service): RedirectResponse
    {
        $issue = $service->issue($request->validated(), $request->user());

        return to_route('issues.show', $issue)->with('success', "{$issue->number} disimpan. Stok sudah dikurangi.");
    }

    public function show(StockIssue $issue): Response
    {
        $issue->load('warehouse:id,code,name', 'user:id,name', 'items.product:id,sku,name,unit');

        return Inertia::render('Issues/Show', [
            'issue' => [
                ...$issue->only('id', 'number', 'recipient', 'purpose'),
                'issued_at' => $issue->issued_at->toIso8601String(),
                'warehouse' => $issue->warehouse->only('code', 'name'),
                'user' => $issue->user->name,
                'items' => $issue->items->map(fn ($i) => [
                    'product' => $i->product->only('id', 'sku', 'name', 'unit'),
                    'quantity' => $i->quantity,
                    'unit_cost' => (float) $i->unit_cost,
                    'value' => round($i->quantity * (float) $i->unit_cost, 2),
                ]),
            ],
        ]);
    }
}
