<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\PurchaseOrderRequest;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\PurchaseOrderService;
use App\Support\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $service) {}

    public function index(Request $request): Response
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString() ?: 'open', // open | all | <status>
            'supplier' => $request->integer('supplier') ?: null,
        ];

        $orders = PurchaseOrder::query()
            ->with('supplier:id,name', 'warehouse:id,code', 'creator:id,name')
            ->withCount('items')
            ->search($filters['q'])
            ->when($filters['status'] === 'open', fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Draft->value, ...PurchaseOrderStatus::openValues()]))
            ->when(! in_array($filters['status'], ['open', 'all'], true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['supplier'], fn ($q, $s) => $q->where('supplier_id', $s))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PurchaseOrder $po) => $this->summary($po));

        return Inertia::render('PurchaseOrders/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'statuses' => $this->statusOptions(),
            'suppliers' => Options::suppliers(),
            'canCreate' => $request->user()->can('create', PurchaseOrder::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', PurchaseOrder::class);

        return Inertia::render('PurchaseOrders/Form', $this->formOptions() + [
            'order' => null,
            // Diisi lewat partial reload saat pengguna menekan "Isi dari stok menipis"
            'suggestions' => Inertia::optional(fn () => $this->service->suggestionsFor(Supplier::query()->findOrFail($request->integer('supplier')))),
        ]);
    }

    public function store(PurchaseOrderRequest $request): RedirectResponse
    {
        Gate::authorize('create', PurchaseOrder::class);
        $po = $this->service->create($request->validated(), $request->user());

        if ($request->boolean('and_submit')) {
            $this->service->submit($po->refresh(), $request->user());

            return to_route('purchase-orders.show', $po)->with('success', "{$po->number} dibuat dan diajukan untuk persetujuan.");
        }

        return to_route('purchase-orders.show', $po)->with('success', "{$po->number} disimpan sebagai draf.");
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        $po = $purchaseOrder->load('supplier', 'warehouse:id,code,name', 'creator:id,name', 'approver:id,name', 'items.product:id,sku,name,unit', 'receipts.user:id,name', 'receipts.items.product:id,sku,name,unit');
        $user = $request->user();

        return Inertia::render('PurchaseOrders/Show', [
            'order' => $this->summary($po) + [
                'order_date' => $po->order_date->toDateString(),
                'notes' => $po->notes,
                'supplier' => $po->supplier->only('id', 'code', 'name', 'contact_person', 'phone', 'email', 'address'),
                'warehouse' => $po->warehouse->only('id', 'code', 'name'),
                'approver' => $po->approver?->name,
                'approved_at' => $po->approved_at?->toIso8601String(),
                'submitted_at' => $po->submitted_at?->toIso8601String(),
                'items' => $po->items->map(fn (PurchaseOrderItem $i) => [
                    'id' => $i->id,
                    'product' => $i->product->only('id', 'sku', 'name', 'unit'),
                    'quantity' => $i->quantity,
                    'received_quantity' => $i->received_quantity,
                    'remaining' => $i->remaining(),
                    'unit_cost' => (float) $i->unit_cost,
                    'subtotal' => round($i->quantity * (float) $i->unit_cost, 2),
                ]),
                'receipts' => $po->receipts->sortByDesc('id')->values()->map(fn (GoodsReceipt $r) => [
                    'id' => $r->id,
                    'number' => $r->number,
                    'delivery_note' => $r->delivery_note,
                    'notes' => $r->notes,
                    'received_at' => $r->received_at->toIso8601String(),
                    'user' => $r->user->name,
                    'items' => $r->items->map(fn ($ri) => ['product' => $ri->product->name, 'unit' => $ri->product->unit, 'quantity' => $ri->quantity]),
                ]),
            ],
            'can' => [
                'update' => $user->can('update', $po),
                'submit' => $user->can('submit', $po),
                'approve' => $user->can('approve', $po),
                'reject' => $user->can('reject', $po),
                'cancel' => $user->can('cancel', $po) && $po->receipts->isEmpty(),
                'receive' => $user->can('receive', $po),
            ],
            // Pesan penjelas bila manajer membuka PO buatannya sendiri
            'ownOrderPendingApproval' => $user->isAdmin() && $po->status === PurchaseOrderStatus::Submitted && $po->created_by === $user->id,
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): Response
    {
        Gate::authorize('update', $purchaseOrder);
        $purchaseOrder->load('items');

        return Inertia::render('PurchaseOrders/Form', $this->formOptions() + [
            'order' => [
                'id' => $purchaseOrder->id,
                'number' => $purchaseOrder->number,
                'supplier_id' => $purchaseOrder->supplier_id,
                'warehouse_id' => $purchaseOrder->warehouse_id,
                'order_date' => $purchaseOrder->order_date->toDateString(),
                'expected_date' => $purchaseOrder->expected_date?->toDateString(),
                'notes' => $purchaseOrder->notes,
                'items' => $purchaseOrder->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity, 'unit_cost' => (float) $i->unit_cost]),
            ],
            'suggestions' => Inertia::optional(fn () => $this->service->suggestionsFor($purchaseOrder->supplier()->firstOrFail())),
        ]);
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('update', $purchaseOrder);
        $this->service->update($purchaseOrder, $request->validated());

        if ($request->boolean('and_submit')) {
            $this->service->submit($purchaseOrder->refresh(), $request->user());

            return to_route('purchase-orders.show', $purchaseOrder)->with('success', "{$purchaseOrder->number} diajukan untuk persetujuan.");
        }

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Perubahan PO disimpan.');
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('submit', $purchaseOrder);
        $this->service->submit($purchaseOrder, $request->user());

        return back()->with('success', "{$purchaseOrder->number} diajukan untuk persetujuan.");
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('approve', $purchaseOrder);
        $this->service->approve($purchaseOrder, $request->user());

        return back()->with('success', "{$purchaseOrder->number} disetujui.");
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('reject', $purchaseOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'alasan']);
        $this->service->reject($purchaseOrder, $request->user(), $data['reason']);

        return back()->with('success', "{$purchaseOrder->number} dikembalikan ke pembuat.");
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('cancel', $purchaseOrder);
        if ($purchaseOrder->receipts()->exists()) {
            return back()->with('error', 'PO yang sudah ada penerimaan barangnya tidak bisa dibatalkan.');
        }
        $this->service->cancel($purchaseOrder);

        return back()->with('success', "{$purchaseOrder->number} dibatalkan.");
    }

    /** Catat penerimaan barang (Bukti Penerimaan Barang). */
    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('receive', $purchaseOrder);
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'delivery_note' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['quantities.*' => 'jumlah diterima', 'delivery_note' => 'nomor surat jalan']);

        $quantities = array_map('intval', array_filter($data['quantities'], fn ($v) => $v !== null && $v !== ''));
        $receipt = $this->service->receive($purchaseOrder, $quantities, $data['delivery_note'] ?? null, $data['notes'] ?? null, $request->user());

        return back()->with('success', "{$receipt->number} dicatat. Stok {$purchaseOrder->warehouse()->value('name')} bertambah.");
    }

    // ------------------------------------------------------------------

    private function summary(PurchaseOrder $po): array
    {
        return [
            'id' => $po->id,
            'number' => $po->number,
            'status' => $po->status->value,
            'status_label' => $po->status->label(),
            'supplier_name' => $po->supplier->name,
            'warehouse_code' => $po->warehouse->code,
            'creator' => $po->creator->name,
            'order_date' => $po->order_date->toDateString(),
            'expected_date' => $po->expected_date?->toDateString(),
            'is_overdue' => $po->isOverdue(),
            'total' => (float) $po->total,
            'items_count' => array_key_exists('items_count', $po->getAttributes()) ? (int) $po->items_count : $po->items->count(),
        ];
    }

    private function statusOptions(): array
    {
        return array_map(fn (PurchaseOrderStatus $s) => ['value' => $s->value, 'label' => $s->label()], PurchaseOrderStatus::cases());
    }

    private function formOptions(): array
    {
        return [
            'suppliers' => Options::suppliers(),
            'warehouses' => Options::warehouses(),
            'products' => Options::products(),
        ];
    }
}
