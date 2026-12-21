<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Models\StockMovement;
use App\Support\Options;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan untuk manajer: nilai persediaan dan rekap pergerakan stok per periode.
 */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $warehouse = $request->integer('warehouse') ?: null;

        return Inertia::render('Reports/Index', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'warehouse' => $warehouse],
            'warehouses' => Options::warehouses(false),
            'valuation' => $this->valuation($warehouse),
            'movementSummary' => $this->movementSummary($from, $to, $warehouse),
            'topIssued' => $this->topIssued($from, $to, $warehouse),
        ]);
    }

    /** Unduh CSV kartu stok seluruh barang dalam periode (bisa dibuka di Excel). */
    public function exportMovements(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $warehouse = $request->integer('warehouse') ?: null;
        $filename = "pergerakan-stok-{$from->toDateString()}-sd-{$to->toDateString()}.csv";

        return response()->streamDownload(function () use ($from, $to, $warehouse) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
            fputcsv($out, ['Tanggal', 'Dokumen', 'Jenis', 'Gudang', 'SKU', 'Barang', 'Jumlah', 'Satuan', 'Harga Pokok', 'Nilai', 'Saldo Gudang', 'Petugas']);

            StockMovement::query()
                ->with('product:id,sku,name,unit', 'warehouse:id,code', 'user:id,name')
                ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
                ->when($warehouse, fn ($q, $w) => $q->where('warehouse_id', $w))
                ->orderBy('id')
                ->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $m) {
                        fputcsv($out, array_map([self::class, 'safeCell'], [
                            $m->created_at->format('Y-m-d H:i'), $m->reference, $m->type->label(), $m->warehouse->code,
                            $m->product->sku, $m->product->name, $m->quantity, $m->product->unit,
                            $m->unit_cost, round($m->quantity * (float) $m->unit_cost, 2), $m->balance_after, $m->user->name,
                        ]));
                    }
                });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Unduh CSV nilai persediaan per barang per gudang. */
    public function exportValuation(Request $request): StreamedResponse
    {
        $warehouse = $request->integer('warehouse') ?: null;

        return response()->streamDownload(function () use ($warehouse) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Gudang', 'SKU', 'Barang', 'Kategori', 'Jumlah', 'Satuan', 'Harga Pokok Rata-rata', 'Nilai']);
            foreach ($this->valuationRows($warehouse) as $r) {
                fputcsv($out, array_map([self::class, 'safeCell'], [
                    $r->warehouse_code, $r->sku, $r->name, $r->category, $r->quantity, $r->unit, $r->avg_cost, round($r->quantity * $r->avg_cost, 2),
                ]));
            }
            fclose($out);
        }, 'nilai-persediaan-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cegah "CSV/formula injection": sel yang diawali = + - @ tab atau CR bisa
     * dieksekusi sebagai rumus oleh Excel, jadi diberi awalan tanda petik.
     * Angka negatif (mis. -5 untuk barang keluar) dibiarkan karena bukan teks berbahaya.
     */
    public static function safeCell(mixed $value): mixed
    {
        if (is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'".$value;
        }

        return $value;
    }

    // ------------------------------------------------------------------

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = CarbonImmutable::parse($request->input('to', today()->toDateString()));
        $from = CarbonImmutable::parse($request->input('from', $to->subDays(29)->toDateString()));

        return [$from, $to];
    }

    private function valuationRows(?int $warehouse)
    {
        return DB::table('stocks')
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->where('stocks.quantity', '>', 0)
            ->when($warehouse, fn ($q, $w) => $q->where('stocks.warehouse_id', $w))
            ->orderBy('warehouses.code')->orderBy('products.name')
            ->get(['warehouses.code as warehouse_code', 'products.sku', 'products.name', 'products.unit', 'categories.name as category', 'stocks.quantity', 'products.avg_cost'])
            ->map(function ($r) {
                $r->quantity = (int) $r->quantity;
                $r->avg_cost = (float) $r->avg_cost;

                return $r;
            });
    }

    /** Nilai persediaan dikelompokkan per kategori. */
    private function valuation(?int $warehouse): array
    {
        $rows = $this->valuationRows($warehouse);
        $byCategory = $rows->groupBy('category')->map(fn ($g, $cat) => [
            'category' => $cat,
            'items' => $g->pluck('sku')->unique()->count(),
            'quantity' => $g->sum('quantity'),
            'value' => round($g->sum(fn ($r) => $r->quantity * $r->avg_cost), 2),
        ])->sortByDesc('value')->values();

        return ['total' => round($byCategory->sum('value'), 2), 'byCategory' => $byCategory->all()];
    }

    /** Jumlah dokumen, unit, dan nilai per jenis pergerakan. */
    private function movementSummary(CarbonImmutable $from, CarbonImmutable $to, ?int $warehouse): array
    {
        $rows = StockMovement::query()
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($warehouse, fn ($q, $w) => $q->where('warehouse_id', $w))
            ->selectRaw('type, count(distinct reference) as documents, sum(quantity) as quantity, sum(quantity * unit_cost) as value')
            ->groupBy('type')
            ->get()
            ->keyBy(fn ($r) => $r->type->value);

        return array_map(fn (MovementType $t) => [
            'type' => $t->value,
            'label' => $t->label(),
            'documents' => (int) ($rows[$t->value]->documents ?? 0),
            'quantity' => (int) ($rows[$t->value]->quantity ?? 0),
            'value' => round((float) ($rows[$t->value]->value ?? 0), 2),
        ], MovementType::cases());
    }

    /** Barang yang paling banyak keluar (nilai). Berguna untuk menentukan stok minimum. */
    private function topIssued(CarbonImmutable $from, CarbonImmutable $to, ?int $warehouse): array
    {
        return StockMovement::query()
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->where('stock_movements.type', MovementType::Issue->value)
            ->whereBetween('stock_movements.created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($warehouse, fn ($q, $w) => $q->where('stock_movements.warehouse_id', $w))
            ->groupBy('products.id', 'products.sku', 'products.name', 'products.unit')
            ->selectRaw('products.id, products.sku, products.name, products.unit, sum(-stock_movements.quantity) as quantity, sum(-stock_movements.quantity * stock_movements.unit_cost) as value')
            ->orderByDesc('value')
            ->limit(10)
            ->get()
            ->map(fn ($r) => ['id' => $r->id, 'sku' => $r->sku, 'name' => $r->name, 'unit' => $r->unit, 'quantity' => (int) $r->quantity, 'value' => round((float) $r->value, 2)])
            ->all();
    }
}
