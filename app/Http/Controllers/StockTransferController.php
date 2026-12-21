<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockDocumentRequest;
use App\Models\StockTransfer;
use App\Services\StockDocumentService;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Transfer barang antargudang (TRF). */
class StockTransferController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();

        return Inertia::render('Transfers/Index', [
            'transfers' => StockTransfer::query()
                ->with('fromWarehouse:id,code', 'toWarehouse:id,code', 'user:id,name')
                ->withCount('items')
                ->withSum('items as total_quantity', 'quantity')
                ->when($q, fn ($query) => $query->where('number', 'like', "%{$q}%"))
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (StockTransfer $t) => [
                    'id' => $t->id,
                    'number' => $t->number,
                    'from' => $t->fromWarehouse->code,
                    'to' => $t->toWarehouse->code,
                    'notes' => $t->notes,
                    'items_count' => (int) $t->items_count,
                    'total_quantity' => (int) $t->total_quantity,
                    'user' => $t->user->name,
                    'transferred_at' => $t->transferred_at->toIso8601String(),
                ]),
            'filters' => ['q' => $q],
            'canCreate' => $request->user()->can('move-stock'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Transfers/Form', [
            'warehouses' => Options::warehouses(),
            'products' => Options::products(),
            'stock' => Options::stockMap(),
        ]);
    }

    public function store(StockDocumentRequest $request, StockDocumentService $service): RedirectResponse
    {
        $transfer = $service->transfer($request->validated(), $request->user());

        return to_route('transfers.show', $transfer)->with('success', "{$transfer->number} disimpan.");
    }

    public function show(StockTransfer $transfer): Response
    {
        $transfer->load('fromWarehouse:id,code,name', 'toWarehouse:id,code,name', 'user:id,name', 'items.product:id,sku,name,unit');

        return Inertia::render('Transfers/Show', [
            'transfer' => [
                ...$transfer->only('id', 'number', 'notes'),
                'transferred_at' => $transfer->transferred_at->toIso8601String(),
                'from' => $transfer->fromWarehouse->only('code', 'name'),
                'to' => $transfer->toWarehouse->only('code', 'name'),
                'user' => $transfer->user->name,
                'items' => $transfer->items->map(fn ($i) => [
                    'product' => $i->product->only('id', 'sku', 'name', 'unit'),
                    'quantity' => $i->quantity,
                ]),
            ],
        ]);
    }
}
