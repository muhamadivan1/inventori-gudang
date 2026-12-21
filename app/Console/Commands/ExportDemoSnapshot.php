<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Stock;
use App\Models\StockIssue;
use App\Models\StockIssueItem;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ekspor isi database (hasil seeder) menjadi JSON untuk mode demo di browser,
 * sehingga demo memakai data yang sama persis dengan aplikasi aslinya.
 * Waktu disimpan sebagai epoch milidetik, tanggal (tanpa jam) sebagai "YYYY-MM-DD".
 */
class ExportDemoSnapshot extends Command
{
    protected $signature = 'demo:export {path=resources/js/demo/snapshot.json}';

    protected $description = 'Ekspor data database ke JSON untuk mode demo (artefak / GitHub Pages)';

    public function handle(): int
    {
        $ms = fn ($dt) => $dt ? (int) Carbon::parse($dt)->getTimestampMs() : null;
        $date = fn ($d) => $d?->toDateString();
        $money = fn ($v) => (float) $v;

        $snapshot = [
            'exported_at' => now()->getTimestampMs(),
            'users' => User::orderBy('id')->get()->map(fn (User $u) => $u->only('id', 'name', 'email', 'department', 'phone', 'is_active') + [
                'role' => $u->role->value,
                'password' => 'Password123', // semua akun demo memakai password ini
            ]),
            'warehouses' => Warehouse::orderBy('id')->get(['id', 'code', 'name', 'address', 'is_active']),
            'categories' => Category::orderBy('id')->get(['id', 'name']),
            'suppliers' => Supplier::orderBy('id')->get(['id', 'code', 'name', 'contact_person', 'phone', 'email', 'address', 'lead_time_days', 'is_active']),
            'products' => Product::orderBy('id')->get()->map(fn (Product $p) => $p->only('id', 'sku', 'name', 'category_id', 'supplier_id', 'unit', 'min_stock', 'reorder_qty', 'description', 'is_active') + [
                'avg_cost' => $money($p->avg_cost),
            ]),
            'stocks' => Stock::orderBy('id')->get(['id', 'product_id', 'warehouse_id', 'quantity']),
            'purchase_orders' => PurchaseOrder::orderBy('id')->get()->map(fn (PurchaseOrder $po) => [
                'id' => $po->id, 'number' => $po->number, 'supplier_id' => $po->supplier_id, 'warehouse_id' => $po->warehouse_id,
                'status' => $po->status->value, 'order_date' => $date($po->order_date), 'expected_date' => $date($po->expected_date),
                'notes' => $po->notes, 'total' => $money($po->total), 'created_by' => $po->created_by, 'approved_by' => $po->approved_by,
                'submitted_at' => $ms($po->submitted_at), 'approved_at' => $ms($po->approved_at), 'created_at' => $ms($po->created_at),
            ]),
            'po_items' => PurchaseOrderItem::orderBy('id')->get()->map(fn ($i) => $i->only('id', 'purchase_order_id', 'product_id', 'quantity', 'received_quantity') + ['unit_cost' => $money($i->unit_cost)]),
            'receipts' => GoodsReceipt::orderBy('id')->get()->map(fn ($r) => $r->only('id', 'number', 'purchase_order_id', 'warehouse_id', 'delivery_note', 'notes', 'user_id') + ['received_at' => $ms($r->received_at)]),
            'receipt_items' => GoodsReceiptItem::orderBy('id')->get()->map(fn ($i) => $i->only('id', 'goods_receipt_id', 'purchase_order_item_id', 'product_id', 'quantity') + ['unit_cost' => $money($i->unit_cost)]),
            'issues' => StockIssue::orderBy('id')->get()->map(fn ($i) => $i->only('id', 'number', 'warehouse_id', 'recipient', 'purpose', 'user_id') + ['issued_at' => $ms($i->issued_at)]),
            'issue_items' => StockIssueItem::orderBy('id')->get()->map(fn ($i) => $i->only('id', 'stock_issue_id', 'product_id', 'quantity') + ['unit_cost' => $money($i->unit_cost)]),
            'transfers' => StockTransfer::orderBy('id')->get()->map(fn ($t) => $t->only('id', 'number', 'from_warehouse_id', 'to_warehouse_id', 'notes', 'user_id') + ['transferred_at' => $ms($t->transferred_at)]),
            'transfer_items' => StockTransferItem::orderBy('id')->get(['id', 'stock_transfer_id', 'product_id', 'quantity']),
            'opnames' => StockOpname::orderBy('id')->get()->map(fn ($o) => $o->only('id', 'number', 'warehouse_id', 'notes', 'created_by', 'posted_by') + [
                'status' => $o->status->value, 'created_at' => $ms($o->created_at), 'submitted_at' => $ms($o->submitted_at), 'posted_at' => $ms($o->posted_at),
            ]),
            'opname_items' => StockOpnameItem::orderBy('id')->get(['id', 'stock_opname_id', 'product_id', 'system_quantity', 'counted_quantity']),
            'movements' => StockMovement::orderBy('id')->get()->map(fn (StockMovement $m) => $m->only('id', 'product_id', 'warehouse_id', 'quantity', 'balance_after', 'reference', 'user_id') + [
                'type' => $m->type->value, 'unit_cost' => $money($m->unit_cost), 'created_at' => $ms($m->created_at),
            ]),
            'notifications' => DB::table('notifications')->orderBy('created_at')->get()->map(fn ($n) => [
                'id' => $n->id, 'user_id' => (int) $n->notifiable_id, 'data' => json_decode($n->data, true),
                'read_at' => $ms($n->read_at), 'created_at' => $ms($n->created_at),
            ]),
        ];

        $path = base_path($this->argument('path'));
        file_put_contents($path, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Snapshot demo ditulis ke {$this->argument('path')} (".count($snapshot['products']).' barang, '.count($snapshot['movements']).' pergerakan).');

        return self::SUCCESS;
    }
}
