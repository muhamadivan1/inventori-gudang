<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema inventori gudang.
 *
 * Prinsip desain:
 * - Jumlah stok per gudang disimpan di tabel `stocks` (cepat dibaca),
 *   sedangkan SETIAP perubahan stok dicatat di `stock_movements` (buku besar / kartu stok).
 *   Jadi saldo stok selalu bisa ditelusuri asal-usulnya.
 * - Nilai persediaan memakai metode rata-rata bergerak (moving average) yang
 *   disimpan di `products.avg_cost` dan diperbarui setiap penerimaan barang.
 * - Dokumen (PO, penerimaan, pengeluaran, transfer, opname) punya nomor unik
 *   yang mudah dibaca manusia, misalnya PO-202612-0001.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 80);
            $table->string('address', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 120);
            $table->string('contact_person', 80)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            // Rata-rata lama pengiriman, dipakai untuk mengisi tanggal perkiraan tiba di PO
            $table->unsignedSmallInteger('lead_time_days')->default(3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 30)->unique();
            $table->string('name', 150);
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            // Pemasok utama: dipakai saat menyusun PO dari daftar stok menipis
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit', 15)->default('pcs');
            // Titik pemesanan ulang (total semua gudang). Di bawah angka ini dianggap "menipis".
            $table->unsignedInteger('min_stock')->default(0);
            // Jumlah pesan standar saat stok menipis
            $table->unsignedInteger('reorder_qty')->default(0);
            // Harga pokok rata-rata bergerak per unit (rupiah)
            $table->decimal('avg_cost', 15, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'name']);
        });

        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0); // unsigned: stok tidak pernah negatif
            $table->timestamps();
            $table->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete(); // gudang tujuan
            $table->string('status', 20)->default('draft')->index();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->decimal('unit_cost', 15, 2);
            $table->unique(['purchase_order_id', 'product_id']); // satu produk satu baris per PO
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('delivery_note', 50)->nullable(); // nomor surat jalan pemasok
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2);
        });

        // Pengeluaran barang (dipakai divisi, dijual, rusak, dsb.)
        Schema::create('stock_issues', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('recipient', 100); // penerima / divisi peminta
            $table->string('purpose', 255)->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('stock_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2); // harga pokok rata-rata saat keluar
        });

        // Perpindahan barang antargudang (langsung, tanpa status "dalam perjalanan")
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('transferred_at');
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
        });

        // Stock opname: penghitungan fisik. Staf gudang menghitung, admin memposting selisihnya.
        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('counting')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('system_quantity'); // stok sistem (diperbarui saat posting)
            $table->unsignedInteger('counted_quantity')->nullable(); // hasil hitung fisik
            $table->unique(['stock_opname_id', 'product_id']);
        });

        // Buku besar pergerakan stok (append-only). Satu baris = satu perubahan di satu gudang.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index(); // receipt, issue, transfer_in, transfer_out, adjustment
            $table->integer('quantity'); // positif = masuk, negatif = keluar
            $table->decimal('unit_cost', 15, 2);
            $table->unsignedInteger('balance_after'); // saldo gudang setelah pergerakan ini
            $table->string('reference', 20); // nomor dokumen sumber
            $table->nullableMorphs('source'); // model dokumen sumber (GoodsReceipt, StockIssue, ...)
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'warehouse_id', 'id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'stock_opname_items', 'stock_opnames', 'stock_transfer_items', 'stock_transfers',
            'stock_issue_items', 'stock_issues', 'goods_receipt_items', 'goods_receipts', 'purchase_order_items',
            'purchase_orders', 'stocks', 'products', 'suppliers', 'categories', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
