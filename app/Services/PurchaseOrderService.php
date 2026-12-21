<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Enums\Role;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Alur purchase order: draf → diajukan → disetujui → diterima (sebagian/lengkap).
 *
 * Kontrol penting (pemisahan tugas / segregation of duties):
 *  - PO tidak bisa disetujui oleh pembuatnya sendiri.
 *  - Barang hanya bisa diterima ke gudang bila PO sudah disetujui,
 *    dan jumlah yang diterima tidak boleh melebihi sisa pesanan.
 */
class PurchaseOrderService
{
    public function __construct(private StockService $stock) {}

    /**
     * Membuat PO baru berstatus draf.
     *
     * @param  array{supplier_id:int, warehouse_id:int, order_date?:string, expected_date?:?string, notes?:?string, items: list<array{product_id:int, quantity:int, unit_cost:float|string}>}  $data
     */
    public function create(array $data, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $user) {
            $po = PurchaseOrder::create([
                'number' => DocumentNumber::next(PurchaseOrder::class, 'PO'),
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'status' => PurchaseOrderStatus::Draft,
                'order_date' => $data['order_date'] ?? today(),
                'expected_date' => $data['expected_date'] ?? $this->defaultExpectedDate($data['supplier_id']),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $this->syncItems($po, $data['items']);

            return $po;
        });
    }

    /** Mengubah isi PO. Hanya boleh saat masih draf. */
    public function update(PurchaseOrder $po, array $data): PurchaseOrder
    {
        $this->ensureStatus($po, PurchaseOrderStatus::Draft, 'PO hanya bisa diubah saat masih draf.');

        return DB::transaction(function () use ($po, $data) {
            $po->update([
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'order_date' => $data['order_date'] ?? $po->order_date,
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $po->items()->delete();
            $this->syncItems($po, $data['items']);

            return $po;
        });
    }

    /** Ajukan PO ke manajer untuk disetujui. */
    public function submit(PurchaseOrder $po, User $user): void
    {
        $this->transition($po, PurchaseOrderStatus::Submitted, ['submitted_at' => now()]);

        Notification::send(
            User::query()->activeWithRole(Role::Admin)->whereKeyNot($user->id)->get(),
            new InventoryNotification('po_submitted', 'PO menunggu persetujuan', "{$po->number} dari {$user->name} senilai Rp ".number_format((float) $po->total, 0, ',', '.').'.', 'purchase-orders.show', ['purchase_order' => $po->id]),
        );
    }

    public function approve(PurchaseOrder $po, User $approver): void
    {
        if ($po->created_by === $approver->id) {
            throw ValidationException::withMessages(['status' => 'PO tidak boleh disetujui oleh pembuatnya sendiri.']);
        }
        $this->transition($po, PurchaseOrderStatus::Approved, ['approved_by' => $approver->id, 'approved_at' => now()]);
        $this->notifyCreator($po, 'po_approved', 'PO disetujui', "{$po->number} disetujui oleh {$approver->name} dan siap dikirim ke pemasok.");
    }

    /** Kembalikan ke draf dengan alasan, agar pembuat bisa memperbaiki. */
    public function reject(PurchaseOrder $po, User $approver, string $reason): void
    {
        $this->transition($po, PurchaseOrderStatus::Draft, ['submitted_at' => null]);
        $this->notifyCreator($po, 'po_rejected', 'PO dikembalikan', "{$po->number} dikembalikan oleh {$approver->name}: {$reason}");
    }

    public function cancel(PurchaseOrder $po): void
    {
        $this->transition($po, PurchaseOrderStatus::Cancelled);
    }

    /**
     * Mencatat penerimaan barang untuk sebuah PO.
     *
     * @param  array<int, int>  $quantities  [purchase_order_item_id => jumlah diterima]
     */
    public function receive(PurchaseOrder $po, array $quantities, ?string $deliveryNote, ?string $notes, User $user): GoodsReceipt
    {
        return DB::transaction(function () use ($po, $quantities, $deliveryNote, $notes, $user) {
            // Kunci PO agar dua penerimaan bersamaan tidak melebihi jumlah pesanan
            $po = PurchaseOrder::query()->lockForUpdate()->with('items.product', 'warehouse')->findOrFail($po->id);
            if (! $po->status->canReceive()) {
                throw ValidationException::withMessages(['items' => 'Barang hanya bisa diterima untuk PO yang sudah disetujui.']);
            }

            // Diurutkan per produk agar urutan penguncian baris stok selalu sama (mencegah deadlock)
            $lines = $po->items->filter(fn ($item) => ($quantities[$item->id] ?? 0) > 0)->sortBy('product_id');
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Isi jumlah diterima minimal untuk satu barang.']);
            }
            foreach ($lines as $item) {
                if ($quantities[$item->id] > $item->remaining()) {
                    throw ValidationException::withMessages(['items' => "Jumlah {$item->product->name} melebihi sisa pesanan ({$item->remaining()} {$item->product->unit})."]);
                }
            }

            $receipt = GoodsReceipt::create([
                'number' => DocumentNumber::next(GoodsReceipt::class, 'BPB'),
                'purchase_order_id' => $po->id,
                'warehouse_id' => $po->warehouse_id,
                'delivery_note' => $deliveryNote,
                'notes' => $notes,
                'user_id' => $user->id,
                'received_at' => now(),
            ]);

            foreach ($lines as $item) {
                $qty = (int) $quantities[$item->id];
                $receipt->items()->create([
                    'purchase_order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $qty,
                    'unit_cost' => $item->unit_cost,
                ]);
                $item->increment('received_quantity', $qty);
                $this->stock->receive($item->product, $po->warehouse, $qty, (float) $item->unit_cost, $receipt->number, $receipt, $user);
            }

            // increment() di atas juga memperbarui atribut model, jadi sisa pesanan sudah terbaru
            $complete = $po->items->every(fn ($item) => $item->remaining() === 0);
            $this->transition($po, $complete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived);
            $this->notifyCreator($po, 'po_received', $complete ? 'Barang diterima lengkap' : 'Barang diterima sebagian', "{$receipt->number} untuk {$po->number} dicatat di {$po->warehouse->name}.");

            return $receipt;
        });
    }

    /**
     * Daftar barang stok menipis dari satu pemasok, lengkap dengan saran jumlah pesan.
     * Dipakai tombol "Isi dari stok menipis" di form PO.
     *
     * Jumlah yang sudah dipesan di PO lain (draf sampai diterima sebagian) ikut dihitung,
     * supaya barang yang sama tidak terpesan dua kali.
     *
     * @return list<array{product_id:int, quantity:int, unit_cost:float}>
     */
    public function suggestionsFor(Supplier $supplier): array
    {
        $products = Product::query()
            ->select('products.*')
            ->withTotalStock()
            ->lowStock()
            ->where('supplier_id', $supplier->id)
            ->orderBy('name')
            ->get();

        $onOrder = PurchaseOrderItem::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Draft->value, ...PurchaseOrderStatus::openValues()]))
            ->selectRaw('product_id, sum(quantity - received_quantity) as remaining')
            ->groupBy('product_id')
            ->pluck('remaining', 'product_id');

        return $products
            ->map(function (Product $p) use ($onOrder) {
                $expected = (int) $p->total_stock + (int) ($onOrder[$p->id] ?? 0);

                return $expected > $p->min_stock ? null : [
                    'product_id' => $p->id,
                    'quantity' => $p->suggestedOrderQty($expected),
                    'unit_cost' => round((float) $p->avg_cost), // dibulatkan ke rupiah penuh sebagai harga acuan
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    // ------------------------------------------------------------------

    private function syncItems(PurchaseOrder $po, array $items): void
    {
        $total = 0;
        foreach ($items as $line) {
            $po->items()->create([
                'product_id' => $line['product_id'],
                'quantity' => (int) $line['quantity'],
                'unit_cost' => $line['unit_cost'],
            ]);
            $total += (int) $line['quantity'] * (float) $line['unit_cost'];
        }
        $po->forceFill(['total' => round($total, 2)])->save();
    }

    private function defaultExpectedDate(int $supplierId): string
    {
        $days = (int) Supplier::query()->whereKey($supplierId)->value('lead_time_days');

        return today()->addDays($days)->toDateString();
    }

    private function transition(PurchaseOrder $po, PurchaseOrderStatus $to, array $extra = []): void
    {
        if (! $po->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "PO berstatus {$po->status->label()} tidak bisa diubah menjadi {$to->label()}.",
            ]);
        }
        $po->update(['status' => $to] + $extra);
    }

    private function ensureStatus(PurchaseOrder $po, PurchaseOrderStatus $status, string $message): void
    {
        if ($po->status !== $status) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function notifyCreator(PurchaseOrder $po, string $kind, string $title, string $message): void
    {
        $creator = User::query()->whereKey($po->created_by)->where('is_active', true)->first();
        $creator?->notify(new InventoryNotification($kind, $title, $message, 'purchase-orders.show', ['purchase_order' => $po->id]));
    }
}
