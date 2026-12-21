<?php

namespace Database\Seeders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Stock;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseOrderService;
use App\Services\StockDocumentService;
use App\Services\StockOpnameService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Data contoh yang realistis untuk distributor perlengkapan kantor
 * "PT Sinar Niaga Nusantara" dengan 3 gudang.
 *
 * Seeder ini TIDAK menulis stok secara langsung. Ia "memutar ulang" 60 hari operasional
 * lewat service yang sama dengan aplikasi (PO → persetujuan → penerimaan, pengeluaran,
 * transfer, stock opname). Hasilnya kartu stok, harga pokok rata-rata, dan notifikasi
 * konsisten seperti pemakaian sungguhan.
 *
 * Angka acak memakai seed tetap (mt_srand) sehingga hasilnya selalu sama.
 */
class DatabaseSeeder extends Seeder
{
    private PurchaseOrderService $po;

    private StockDocumentService $docs;

    private StockOpnameService $opnames;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Warehouse> */
    private array $warehouses = [];

    /** Harga beli acuan per SKU (hanya untuk simulasi). @var array<string, int> */
    private array $baseCost = [];

    public function run(): void
    {
        mt_srand(42);
        $this->po = app(PurchaseOrderService::class);
        $this->docs = app(StockDocumentService::class);
        $this->opnames = app(StockOpnameService::class);

        $today = CarbonImmutable::now();
        // Mulai 60 hari lalu, pukul 08:00
        Carbon::setTestNow($today->subDays(60)->setTime(8, 0));

        $this->seedUsers();
        $this->seedWarehouses();
        $suppliers = $this->seedSuppliers();
        $this->seedProducts($suppliers);

        $this->openingStock($suppliers);
        $this->simulateDays($today);
        $this->finalTouches($today);

        Carbon::setTestNow(); // kembalikan jam normal
    }

    // ------------------------------------------------------------------ master data

    private function seedUsers(): void
    {
        $people = [
            'admin' => ['Rina Kusumawati', 'admin@inventori.test', Role::Admin, 'Gudang'],
            'purchasing' => ['Fajar Nugraha', 'purchasing@inventori.test', Role::Purchasing, 'Pembelian'],
            'purchasing2' => ['Maya Anggraini', 'maya@inventori.test', Role::Purchasing, 'Pembelian'],
            'warehouse' => ['Agus Setiawan', 'gudang@inventori.test', Role::Warehouse, 'Gudang Bandung'],
            'warehouse2' => ['Dewi Lestari', 'dewi@inventori.test', Role::Warehouse, 'Gudang Jakarta'],
            'warehouse3' => ['Bayu Pratama', 'bayu@inventori.test', Role::Warehouse, 'Gudang Cimahi'],
        ];
        foreach ($people as $key => [$name, $email, $role, $dept]) {
            $this->users[$key] = User::create([
                'name' => $name, 'email' => $email, 'password' => 'Password123',
                'role' => $role, 'department' => $dept, 'phone' => '08'.mt_rand(1100000000, 1399999999),
            ]);
        }
    }

    private function seedWarehouses(): void
    {
        $this->warehouses = [
            'BDG' => Warehouse::create(['code' => 'BDG', 'name' => 'Gudang Utama Bandung', 'address' => 'Jl. Soekarno-Hatta No. 512, Bandung']),
            'JKT' => Warehouse::create(['code' => 'JKT', 'name' => 'Gudang Cabang Jakarta', 'address' => 'Kawasan Pergudangan Cakung Blok C-7, Jakarta Timur']),
            'CMH' => Warehouse::create(['code' => 'CMH', 'name' => 'Gudang Cimahi', 'address' => 'Jl. Industri Cimahi No. 21, Cimahi']),
        ];
    }

    /** @return array<string, Supplier> */
    private function seedSuppliers(): array
    {
        $rows = [
            'ATK' => ['SUP-ATK', 'CV Sumber Alat Tulis', 'Hendra Wijaya', 'Jl. Otista No. 88, Bandung', 2],
            'KRT' => ['SUP-KRT', 'PT Kertas Prima Lestari', 'Lina Marlina', 'Jl. Raya Bekasi Km 18, Jakarta Timur', 4],
            'BRS' => ['SUP-BRS', 'CV Bersih Jaya Abadi', 'Ujang Supriatna', 'Jl. Kopo No. 210, Bandung', 3],
            'ELK' => ['SUP-ELK', 'PT Mitra Elektronik Kantor', 'Steven Halim', 'Mangga Dua Square Lt. 2, Jakarta Utara', 5],
            'PNT' => ['SUP-PNT', 'UD Pantry Sejahtera', 'Siti Rohmah', 'Pasar Caringin Blok F, Bandung', 2],
            'KMS' => ['SUP-KMS', 'PT Kemasan Kardus Indonesia', 'Rudi Hartono', 'Kawasan Industri Jababeka II, Cikarang', 6],
        ];
        $suppliers = [];
        foreach ($rows as $key => [$code, $name, $contact, $address, $lead]) {
            $suppliers[$key] = Supplier::create([
                'code' => $code, 'name' => $name, 'contact_person' => $contact, 'address' => $address,
                'phone' => '0'.mt_rand(21, 22).'-'.mt_rand(5000000, 7999999),
                'email' => strtolower(str_replace(' ', '', explode(' ', $contact)[0])).'@'.strtolower(substr($code, 4)).'-supplier.co.id',
                'lead_time_days' => $lead,
            ]);
        }

        return $suppliers;
    }

    /** @param array<string, Supplier> $suppliers */
    private function seedProducts(array $suppliers): void
    {
        $categories = [];
        foreach (['ATK' => 'Alat Tulis Kantor', 'KRT' => 'Kertas & Cetak', 'BRS' => 'Kebersihan', 'ELK' => 'Elektronik & Aksesoris', 'PNT' => 'Pantry', 'KMS' => 'Kemasan'] as $key => $name) {
            $categories[$key] = Category::create(['name' => $name]);
        }

        // [kode supplier/kategori, SKU, nama, satuan, harga beli, stok minimum, jumlah pesan ulang]
        $items = [
            ['ATK', 'ATK-001', 'Pulpen Gel Hitam 0.5 mm', 'box', 42000, 20, 60],
            ['ATK', 'ATK-002', 'Pensil 2B', 'box', 28000, 10, 30],
            ['ATK', 'ATK-003', 'Spidol Whiteboard Biru', 'box', 65000, 8, 24],
            ['ATK', 'ATK-004', 'Stabilo Highlighter Kuning', 'pak', 36000, 10, 30],
            ['ATK', 'ATK-005', 'Stapler Ukuran Sedang', 'pcs', 38500, 5, 15],
            ['ATK', 'ATK-006', 'Isi Staples No. 10', 'box', 4500, 40, 120],
            ['ATK', 'ATK-007', 'Map Plastik Kancing F4', 'pak', 27500, 15, 40],
            ['ATK', 'ATK-008', 'Binder Clip No. 155', 'box', 14000, 15, 40],
            ['ATK', 'ATK-009', 'Lakban Bening 2 inch', 'roll', 9500, 30, 100],
            ['ATK', 'ATK-010', 'Gunting Kertas Besar', 'pcs', 17500, 5, 12],
            ['KRT', 'KRT-001', 'Kertas HVS A4 70 gsm', 'rim', 46500, 60, 200],
            ['KRT', 'KRT-002', 'Kertas HVS F4 70 gsm', 'rim', 51000, 40, 120],
            ['KRT', 'KRT-003', 'Kertas HVS A4 80 gsm', 'rim', 56000, 25, 80],
            ['KRT', 'KRT-004', 'Amplop Coklat Folio', 'pak', 32000, 10, 30],
            ['KRT', 'KRT-005', 'Sticky Notes 3x3', 'pak', 21000, 15, 40],
            ['KRT', 'KRT-006', 'Kertas Continuous Form 3 Ply', 'box', 385000, 4, 10],
            ['BRS', 'BRS-001', 'Cairan Pembersih Lantai 5 L', 'botol', 68000, 10, 30],
            ['BRS', 'BRS-002', 'Sabun Cuci Tangan Refill 2 L', 'botol', 47000, 12, 36],
            ['BRS', 'BRS-003', 'Tisu Gulung Isi 10', 'pak', 39500, 30, 90],
            ['BRS', 'BRS-004', 'Kantong Sampah Hitam Besar', 'pak', 18000, 20, 60],
            ['BRS', 'BRS-005', 'Kain Pel Microfiber', 'pcs', 32000, 6, 20],
            ['BRS', 'BRS-006', 'Pengharum Ruangan Gel', 'pcs', 12500, 20, 60],
            ['ELK', 'ELK-001', 'Tinta Printer Hitam 664', 'botol', 78000, 12, 36],
            ['ELK', 'ELK-002', 'Toner Laser 85A', 'pcs', 315000, 4, 12],
            ['ELK', 'ELK-003', 'Mouse USB Optik', 'pcs', 55000, 8, 20],
            ['ELK', 'ELK-004', 'Keyboard USB Standar', 'pcs', 89000, 5, 15],
            ['ELK', 'ELK-005', 'Baterai AA Alkaline isi 4', 'pak', 31000, 15, 40],
            ['ELK', 'ELK-006', 'Flashdisk 32 GB', 'pcs', 72000, 6, 20],
            ['ELK', 'ELK-007', 'Kabel HDMI 1.5 m', 'pcs', 45000, 5, 15],
            ['PNT', 'PNT-001', 'Kopi Bubuk 1 kg', 'pak', 98000, 6, 18],
            ['PNT', 'PNT-002', 'Gula Pasir 1 kg', 'kg', 17500, 20, 60],
            ['PNT', 'PNT-003', 'Teh Celup isi 50', 'box', 26000, 12, 36],
            ['PNT', 'PNT-004', 'Air Mineral Galon 19 L', 'unit', 21000, 15, 45],
            ['PNT', 'PNT-005', 'Gelas Kertas 6.5 oz isi 50', 'pak', 19500, 20, 60],
            ['KMS', 'KMS-001', 'Kardus Box 40x30x30', 'pcs', 8500, 100, 300],
            ['KMS', 'KMS-002', 'Bubble Wrap 125 cm x 50 m', 'roll', 165000, 4, 12],
            ['KMS', 'KMS-003', 'Plastik Wrapping Stretch Film', 'roll', 98000, 6, 18],
            ['KMS', 'KMS-004', 'Label Pengiriman A6 isi 500', 'roll', 72000, 5, 15],
        ];

        foreach ($items as [$key, $sku, $name, $unit, $cost, $min, $reorder]) {
            Product::create([
                'sku' => $sku, 'name' => $name, 'unit' => $unit, 'category_id' => $categories[$key]->id,
                'supplier_id' => $suppliers[$key]->id, 'min_stock' => $min, 'reorder_qty' => $reorder,
            ]);
            $this->baseCost[$sku] = $cost;
        }
        // Satu barang lama yang sudah tidak dijual lagi
        Product::create([
            'sku' => 'ELK-099', 'name' => 'Tinta Pita Printer Dot Matrix', 'unit' => 'pcs', 'category_id' => $categories['ELK']->id,
            'supplier_id' => $suppliers['ELK']->id, 'min_stock' => 0, 'reorder_qty' => 0, 'is_active' => false,
            'description' => 'Tidak dipakai lagi sejak printer dot matrix diganti.',
        ]);
    }

    // ------------------------------------------------------------------ simulasi

    /** Harga beli acuan, divariasikan ±6% agar harga pokok rata-rata ikut bergerak. */
    private function costOf(Product $product): float
    {
        return round(($this->baseCost[$product->sku] ?? 10000) * (mt_rand(94, 106) / 100), -2);
    }

    /** Stok awal: PO besar ke gudang Bandung & Jakarta, disetujui dan diterima. */
    private function openingStock(array $suppliers): void
    {
        foreach ($suppliers as $supplier) {
            $products = Product::query()->where('supplier_id', $supplier->id)->where('is_active', true)->get();
            foreach (['BDG' => 1.0, 'JKT' => 0.5, 'CMH' => 0.3] as $wh => $factor) {
                $lines = $products->map(fn (Product $p) => [
                    'product_id' => $p->id,
                    'quantity' => (int) ceil($p->reorder_qty * $factor),
                    'unit_cost' => $this->costOf($p),
                ])->all();
                $order = $this->createAndApprove($supplier, $this->warehouses[$wh], $lines);
                $this->receiveAll($order, $this->warehouseUserFor($wh));
            }
        }
    }

    private function simulateDays(CarbonImmutable $today): void
    {
        $recipients = ['Divisi Keuangan', 'Divisi Penjualan', 'Divisi SDM', 'Toko Cabang Dago', 'Toko Cabang Buah Batu', 'Pelanggan: CV Maju Bersama', 'Pelanggan: Sekolah Bina Insani', 'Divisi Operasional', 'Pelanggan: Klinik Sehat Medika'];
        $purposes = ['Kebutuhan operasional bulanan', 'Pesanan pelanggan', 'Permintaan rutin divisi', 'Penggantian barang rusak', 'Persiapan acara kantor'];

        for ($day = $today->subDays(58); $day->lt($today->startOfDay()); $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            // Pagi: manajer memproses PO yang diajukan kemarin
            Carbon::setTestNow($day->setTime(8, mt_rand(5, 40)));
            foreach (PurchaseOrder::query()->where('status', PurchaseOrderStatus::Submitted)->get() as $order) {
                // Satu PO dikembalikan sekali agar riwayat penolakan ikut terlihat di data contoh
                if ($order->id % 7 === 0 && $order->notes === null) {
                    $order->update(['notes' => 'Direvisi: harga disesuaikan setelah negosiasi.']);
                    $this->po->reject($order, $this->users['admin'], 'Mohon negosiasi ulang harga, di atas harga pembelian terakhir.');
                    $order->refresh();
                    $this->po->submit($order, $this->users['purchasing']);

                    continue;
                }
                $this->po->approve($order, $this->users['admin']);
            }

            // Siang: barang datang untuk PO yang sudah disetujui dan sudah waktunya tiba
            Carbon::setTestNow($day->setTime(10, mt_rand(0, 59)));
            $arriving = PurchaseOrder::query()
                ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
                ->whereDate('expected_date', '<=', $day)
                ->get();
            foreach ($arriving as $order) {
                $code = Warehouse::query()->whereKey($order->warehouse_id)->value('code');
                // Sekitar 1 dari 4 pengiriman datang sebagian dulu
                if ($order->status === PurchaseOrderStatus::Approved && mt_rand(1, 4) === 1) {
                    $this->receivePart($order, $this->warehouseUserFor($code));
                } else {
                    $this->receiveAll($order, $this->warehouseUserFor($code));
                }
            }

            // Sepanjang hari: pengeluaran barang
            $issues = mt_rand(3, 6);
            for ($i = 0; $i < $issues; $i++) {
                Carbon::setTestNow($day->setTime(mt_rand(9, 16), mt_rand(0, 59)));
                $wh = $this->pickWeighted(['BDG' => 5, 'JKT' => 3, 'CMH' => 2]);
                $this->randomIssue($wh, $recipients[array_rand($recipients)], $purposes[array_rand($purposes)]);
            }

            // Senin: transfer rutin dari Bandung ke Jakarta untuk barang yang mulai menipis di Jakarta
            if ($day->isMonday()) {
                Carbon::setTestNow($day->setTime(13, 30));
                $this->replenishBranch('BDG', 'JKT');
            }

            // Selasa & Kamis sore: staf pembelian menyusun PO dari daftar stok menipis
            if ($day->isTuesday() || $day->isThursday()) {
                Carbon::setTestNow($day->setTime(15, mt_rand(0, 45)));
                $this->reorderLowStock();
            }

            // Stock opname bulanan di Jakarta (hari ke-30 dari sekarang)
            if ($day->isSameDay($today->subDays(30)) || ($day->gt($today->subDays(30)) && ! StockOpname::query()->exists() && $day->isWeekday())) {
                $this->monthlyOpname($day, 'JKT');
            }
        }
    }

    /** Kondisi akhir yang memperlihatkan semua status di tampilan. */
    private function finalTouches(CarbonImmutable $today): void
    {
        Carbon::setTestNow($today->subHours(2));

        // Pagi ini staf pembelian sudah mengajukan PO untuk barang yang menipis (menunggu persetujuan)
        $this->reorderLowStock();

        // PO yang sudah diajukan pagi ini dan menunggu persetujuan manajer
        $pantry = Supplier::query()->where('code', 'SUP-PNT')->firstOrFail();
        $waiting = $this->po->create([
            'supplier_id' => $pantry->id, 'warehouse_id' => $this->warehouses['BDG']->id, 'order_date' => today()->toDateString(),
            'notes' => 'Persediaan pantry untuk acara akhir tahun kantor.',
            'items' => Product::query()->where('supplier_id', $pantry->id)->orderBy('sku')->limit(3)->get()
                ->map(fn ($p) => ['product_id' => $p->id, 'quantity' => $p->reorder_qty, 'unit_cost' => round((float) $p->avg_cost)])->all(),
        ], $this->users['purchasing']);
        $this->po->submit($waiting, $this->users['purchasing']);

        // PO draf milik staf pembelian (belum diajukan)
        $atk = Supplier::query()->where('code', 'SUP-ATK')->firstOrFail();
        $products = Product::query()->where('supplier_id', $atk->id)->orderBy('sku')->limit(3)->get();
        $this->po->create([
            'supplier_id' => $atk->id, 'warehouse_id' => $this->warehouses['CMH']->id, 'order_date' => today()->toDateString(),
            'notes' => 'Stok awal tahun ajaran baru untuk pelanggan sekolah.',
            'items' => $products->map(fn ($p) => ['product_id' => $p->id, 'quantity' => $p->reorder_qty, 'unit_cost' => (float) $p->avg_cost])->all(),
        ], $this->users['purchasing2']);

        // PO dibatalkan (pemasok tidak sanggup memenuhi)
        $kms = Supplier::query()->where('code', 'SUP-KMS')->firstOrFail();
        $cancelled = $this->po->create([
            'supplier_id' => $kms->id, 'warehouse_id' => $this->warehouses['JKT']->id, 'order_date' => today()->subDays(5)->toDateString(),
            'notes' => 'Pemasok menginformasikan stok kosong sampai bulan depan.',
            'items' => [['product_id' => Product::query()->where('sku', 'KMS-002')->value('id'), 'quantity' => 10, 'unit_cost' => 165000]],
        ], $this->users['purchasing']);
        $this->po->submit($cancelled, $this->users['purchasing']);
        $this->po->cancel($cancelled->refresh());

        // PO terlambat: disetujui, perkiraan tiba sudah lewat, belum datang
        $elk = Supplier::query()->where('code', 'SUP-ELK')->firstOrFail();
        Carbon::setTestNow($today->subDays(9)->setTime(14, 0));
        $late = $this->createAndApprove($elk, $this->warehouses['BDG'], [
            ['product_id' => Product::query()->where('sku', 'ELK-002')->value('id'), 'quantity' => 12, 'unit_cost' => 312000],
            ['product_id' => Product::query()->where('sku', 'ELK-006')->value('id'), 'quantity' => 20, 'unit_cost' => 71000],
        ]);
        $late->update(['notes' => 'Pemasok menunggu kiriman dari distributor pusat.']);
        // Flashdisk sudah datang sebagian, toner belum
        Carbon::setTestNow($today->subDays(4)->setTime(10, 20));
        $late->load('items.product');
        $flashdisk = $late->items->first(fn ($i) => $i->product->sku === 'ELK-006');
        $this->po->receive($late, [$flashdisk->id => 8], 'SJ-77120', 'Toner belum tersedia di pemasok.', $this->users['warehouse']);

        // Stock opname di Cimahi yang sedang berjalan (sebagian sudah dihitung)
        Carbon::setTestNow($today->subHours(3));
        $running = $this->opnames->start($this->warehouses['CMH'], Category::query()->where('name', 'Kebersihan')->value('id'), 'Opname rutin kategori kebersihan.', $this->users['warehouse3']);
        $running->load('items');
        $counts = [];
        foreach ($running->items->take(3) as $item) {
            $counts[$item->id] = $item->system_quantity;
        }
        $this->opnames->saveCounts($running, $counts);

        // Pagi ini ada pengeluaran besar, sehingga dua barang baru saja menipis dan belum dipesan.
        // (Di demo, tombol "Isi dari stok menipis" untuk pemasoknya langsung berisi saran.)
        Carbon::setTestNow($today->subHour());
        foreach (['BRS-002' => 3, 'KRT-003' => 8] as $sku => $qty) {
            $product = Product::query()->where('sku', $sku)->firstOrFail();
            $stock = Stock::query()->where('product_id', $product->id)->orderByDesc('quantity')->firstOrFail();
            $code = Warehouse::query()->whereKey($stock->warehouse_id)->value('code');
            $this->docs->issue([
                'warehouse_id' => $stock->warehouse_id, 'recipient' => 'Pelanggan: Kantor Notaris Wijaya', 'purpose' => 'Pesanan pelanggan',
                'items' => [['product_id' => $product->id, 'quantity' => min($qty, $stock->quantity)]],
            ], $this->warehouseUserFor($code));
        }
    }

    // ------------------------------------------------------------------ helper

    private function createAndApprove(Supplier $supplier, Warehouse $warehouse, array $lines): PurchaseOrder
    {
        $order = $this->po->create([
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'order_date' => today()->toDateString(), 'items' => $lines,
        ], $this->users['purchasing']);
        $this->po->submit($order, $this->users['purchasing']);
        $this->po->approve($order->refresh(), $this->users['admin']);

        return $order->refresh();
    }

    private function receiveAll(PurchaseOrder $order, User $user): void
    {
        $order->load('items');
        $qty = $order->items->mapWithKeys(fn ($i) => [$i->id => $i->remaining()])->filter()->all();
        if ($qty) {
            $this->po->receive($order, $qty, 'SJ-'.mt_rand(10000, 99999), null, $user);
        }
    }

    private function receivePart(PurchaseOrder $order, User $user): void
    {
        $order->load('items');
        $qty = $order->items->mapWithKeys(fn ($i) => [$i->id => (int) floor($i->remaining() * 0.6)])->filter()->all();
        if ($qty) {
            $this->po->receive($order, $qty, 'SJ-'.mt_rand(10000, 99999), 'Sisa barang menyusul minggu depan.', $user);
        } else {
            $this->receiveAll($order, $user);
        }
    }

    private function randomIssue(string $wh, string $recipient, string $purpose): void
    {
        $available = Stock::query()->where('warehouse_id', $this->warehouses[$wh]->id)->where('quantity', '>', 0)->get();
        if ($available->isEmpty()) {
            return;
        }
        $products = Product::query()->whereKey($available->pluck('product_id'))->get()->keyBy('id');

        $lines = [];
        foreach ($this->shuffled($available)->take(mt_rand(1, 4)) as $stock) {
            $product = $products[$stock->product_id];
            $max = max(1, (int) ceil($product->reorder_qty / ($wh === 'BDG' ? 4 : 7)));
            $lines[] = ['product_id' => $product->id, 'quantity' => mt_rand(1, min($stock->quantity, $max))];
        }

        $this->docs->issue([
            'warehouse_id' => $this->warehouses[$wh]->id, 'recipient' => $recipient, 'purpose' => $purpose, 'items' => $lines,
        ], $this->warehouseUserFor($wh));
    }

    private function replenishBranch(string $from, string $to): void
    {
        $fromId = $this->warehouses[$from]->id;
        $toStock = Stock::query()->where('warehouse_id', $this->warehouses[$to]->id)->pluck('quantity', 'product_id');
        $fromStock = Stock::query()->where('warehouse_id', $fromId)->where('quantity', '>', 10)->get();

        $lines = [];
        foreach ($this->shuffled($fromStock) as $stock) {
            if (($toStock[$stock->product_id] ?? 0) < 15 && count($lines) < 4) {
                $lines[] = ['product_id' => $stock->product_id, 'quantity' => (int) min(floor($stock->quantity / 3), 20)];
            }
        }
        $lines = array_values(array_filter($lines, fn ($l) => $l['quantity'] > 0));
        if ($lines) {
            $this->docs->transfer([
                'from_warehouse_id' => $fromId, 'to_warehouse_id' => $this->warehouses[$to]->id,
                'notes' => 'Pengisian rutin stok cabang Jakarta.', 'items' => $lines,
            ], $this->users['warehouse']);
        }
    }

    /** Satu PO per pemasok untuk barang yang stoknya menipis dan belum dipesan. */
    private function reorderLowStock(): void
    {
        $alreadyOrdered = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Draft->value, ...PurchaseOrderStatus::openValues()]))
            ->pluck('product_id')->unique();

        foreach (Supplier::query()->where('is_active', true)->get() as $supplier) {
            $lines = array_values(array_filter(
                $this->po->suggestionsFor($supplier),
                fn ($l) => ! $alreadyOrdered->contains($l['product_id']),
            ));
            if (! $lines) {
                continue;
            }
            $lines = array_map(fn ($l) => ['unit_cost' => round($l['unit_cost'] * (mt_rand(97, 104) / 100), -2)] + $l, $lines);
            $buyer = mt_rand(0, 1) ? $this->users['purchasing'] : $this->users['purchasing2'];
            $order = $this->po->create([
                'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouses['BDG']->id,
                'order_date' => today()->toDateString(), 'items' => $lines,
            ], $buyer);
            $this->po->submit($order, $buyer);
        }
    }

    private function monthlyOpname(CarbonImmutable $day, string $wh): void
    {
        Carbon::setTestNow($day->setTime(16, 0));
        $opname = $this->opnames->start($this->warehouses[$wh], null, 'Opname bulanan seluruh barang.', $this->warehouseUserFor($wh));
        $opname->load('items');

        // Sebagian kecil barang punya selisih (rusak / hilang / salah catat)
        $counts = [];
        foreach ($opname->items as $item) {
            $diff = mt_rand(1, 10) === 1 ? -mt_rand(1, 3) : (mt_rand(1, 25) === 1 ? 1 : 0);
            $counts[$item->id] = max(0, $item->system_quantity + $diff);
        }
        $this->opnames->saveCounts($opname, $counts);
        $this->opnames->submit($opname->refresh());

        Carbon::setTestNow($day->setTime(17, 15));
        $this->opnames->post($opname->refresh(), $this->users['admin']);
    }

    private function warehouseUserFor(string $code): User
    {
        return match ($code) {
            'JKT' => $this->users['warehouse2'],
            'CMH' => $this->users['warehouse3'],
            default => $this->users['warehouse'],
        };
    }

    /**
     * Acak urutan memakai mt_rand() yang sudah di-seed, agar hasil seeder selalu sama.
     * (Collection::shuffle() memakai generator acak sendiri sehingga hasilnya berubah-ubah.)
     */
    private function shuffled(Collection $items): Collection
    {
        $list = $items->values()->all();
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }

        return collect($list);
    }

    /** @param array<string, int> $weights */
    private function pickWeighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
