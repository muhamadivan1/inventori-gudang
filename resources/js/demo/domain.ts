/**
 * Aturan bisnis inventori versi TypeScript untuk mode demo.
 *
 * Isinya adalah "port" dari service Laravel:
 *   - StockService          → move(), receive(), issue(), transfer(), adjustTo()
 *   - PurchaseOrderService  → createPo(), submitPo(), approvePo(), rejectPo(), cancelPo(), receivePo()
 *   - StockDocumentService  → createIssue(), createTransfer()
 *   - StockOpnameService    → startOpname(), saveCounts(), submitOpname(), postOpname(), ...
 *   - DocumentNumber        → nextNumber()
 * Pesan error dibuat sama persis dengan versi PHP agar perilaku demo identik.
 */
import type { MovementType, PoStatus, Role } from '@/types';
import type { DemoDb, MovementRow, PoRow, ProductRow, UserRow, WarehouseRow } from './types';

/** Kesalahan validasi aturan bisnis (padanan ValidationException di Laravel). */
export class DomainError extends Error {
    constructor(
        public field: string,
        message: string,
    ) {
        super(message);
    }
}

export const ROLE_LABEL: Record<Role, string> = { admin: 'Manajer Gudang', purchasing: 'Staf Pembelian', warehouse: 'Staf Gudang' };
export const PO_LABEL: Record<PoStatus, string> = {
    draft: 'Draf',
    submitted: 'Menunggu Persetujuan',
    approved: 'Disetujui',
    partially_received: 'Diterima Sebagian',
    received: 'Diterima Lengkap',
    cancelled: 'Dibatalkan',
};
export const OPNAME_LABEL = { counting: 'Sedang Dihitung', submitted: 'Menunggu Posting', posted: 'Diposting', cancelled: 'Dibatalkan' } as const;
export const MOVEMENT_LABEL: Record<MovementType, string> = {
    receipt: 'Penerimaan',
    issue: 'Pengeluaran',
    transfer_in: 'Transfer Masuk',
    transfer_out: 'Transfer Keluar',
    adjustment: 'Penyesuaian',
};

/** Transisi status PO yang sah (sama dengan App\Enums\PurchaseOrderStatus). */
const PO_TRANSITIONS: Record<PoStatus, PoStatus[]> = {
    draft: ['submitted', 'cancelled'],
    submitted: ['approved', 'draft', 'cancelled'],
    approved: ['partially_received', 'received', 'cancelled'],
    partially_received: ['partially_received', 'received'],
    received: [],
    cancelled: [],
};
export const PO_OPEN: PoStatus[] = ['submitted', 'approved', 'partially_received'];
export const canReceive = (s: PoStatus) => s === 'approved' || s === 'partially_received';

export const round2 = (n: number) => Math.round(n * 100) / 100;
const rupiah = (n: number) => `Rp ${Math.round(n).toLocaleString('id-ID')}`;

/** Tanggal "YYYY-MM-DD" untuk saat ini di WIB. */
export const todayWib = (now = Date.now()) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date(now));
export const addDays = (date: string, days: number) => {
    const d = new Date(`${date}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
};

export class Inventory {
    constructor(public db: DemoDb) {}

    private id() {
        return this.db.seq++;
    }

    // ------------------------------------------------------------ lookup
    product(id: number) {
        const p = this.db.products.find((x) => x.id === id);
        if (!p) throw new DomainError('items', 'Barang tidak ditemukan.');
        return p;
    }
    warehouse(id: number) {
        const w = this.db.warehouses.find((x) => x.id === id);
        if (!w) throw new DomainError('warehouse_id', 'Gudang tidak ditemukan.');
        return w;
    }
    qtyAt(productId: number, warehouseId: number) {
        return this.db.stocks.find((s) => s.product_id === productId && s.warehouse_id === warehouseId)?.quantity ?? 0;
    }
    totalStock(productId: number) {
        return this.db.stocks.filter((s) => s.product_id === productId).reduce((sum, s) => sum + s.quantity, 0);
    }
    isLow(p: ProductRow) {
        return p.is_active && p.min_stock > 0 && this.totalStock(p.id) <= p.min_stock;
    }
    suggestedQty(p: ProductRow, current: number) {
        return Math.max(p.reorder_qty, p.min_stock * 2 - current, 1);
    }

    /** PO-202612-0007: berurutan per bulan per jenis dokumen. */
    nextNumber(prefix: string, existing: { number: string }[]) {
        const now = new Date();
        const period = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit' }).format(now).replace('-', '');
        const base = `${prefix}-${period}-`;
        const last = existing
            .map((d) => d.number)
            .filter((n) => n.startsWith(base))
            .sort()
            .at(-1);
        const seq = last ? Number(last.slice(base.length)) + 1 : 1;
        return base + String(seq).padStart(4, '0');
    }

    notify(userIds: number[], kind: string, title: string, message: string, route: string, params: Record<string, number>) {
        for (const user_id of userIds) {
            this.db.notifications.push({ id: `n${this.id()}`, user_id, data: { kind, title, message, route, params }, read_at: null, created_at: Date.now() });
        }
    }
    private usersWithRole(...roles: Role[]) {
        return this.db.users.filter((u) => u.is_active && roles.includes(u.role)).map((u) => u.id);
    }

    // ------------------------------------------------------------ StockService
    /**
     * Satu-satunya fungsi yang mengubah stok. Menolak stok negatif dan
     * mencatat satu baris kartu stok. Dipanggil di dalam transaction().
     */
    private move(p: ProductRow, w: WarehouseRow, delta: number, type: MovementType, unitCost: number, reference: string, user: UserRow): MovementRow {
        let stock = this.db.stocks.find((s) => s.product_id === p.id && s.warehouse_id === w.id);
        if (!stock) {
            stock = { id: this.id(), product_id: p.id, warehouse_id: w.id, quantity: 0 };
            this.db.stocks.push(stock);
        }
        if (stock.quantity + delta < 0) {
            throw new DomainError('items', `Stok ${p.name} di ${w.name} tidak cukup. Tersedia ${stock.quantity} ${p.unit}, diminta ${Math.abs(delta)}.`);
        }
        stock.quantity += delta;
        const m: MovementRow = {
            id: this.id(),
            product_id: p.id,
            warehouse_id: w.id,
            type,
            quantity: delta,
            unit_cost: round2(unitCost),
            balance_after: stock.quantity,
            reference,
            user_id: user.id,
            created_at: Date.now(),
        };
        this.db.movements.push(m);
        return m;
    }

    receive(p: ProductRow, w: WarehouseRow, qty: number, unitCost: number, reference: string, user: UserRow) {
        const before = this.totalStock(p.id);
        // Harga pokok rata-rata bergerak (dihitung dari total semua gudang)
        p.avg_cost = round2(before + qty > 0 ? (before * p.avg_cost + qty * unitCost) / (before + qty) : unitCost);
        return this.move(p, w, qty, 'receipt', unitCost, reference, user);
    }

    issue(p: ProductRow, w: WarehouseRow, qty: number, reference: string, user: UserRow) {
        const before = this.totalStock(p.id);
        const m = this.move(p, w, -qty, 'issue', p.avg_cost, reference, user);
        this.notifyIfLow(p, before, before - qty);
        return m;
    }

    transfer(p: ProductRow, from: WarehouseRow, to: WarehouseRow, qty: number, reference: string, user: UserRow) {
        this.move(p, from, -qty, 'transfer_out', p.avg_cost, reference, user);
        this.move(p, to, qty, 'transfer_in', p.avg_cost, reference, user);
    }

    adjustTo(p: ProductRow, w: WarehouseRow, counted: number, reference: string, user: UserRow) {
        const delta = counted - this.qtyAt(p.id, w.id);
        if (delta === 0) return null;
        const before = this.totalStock(p.id);
        const m = this.move(p, w, delta, 'adjustment', p.avg_cost, reference, user);
        if (delta < 0) this.notifyIfLow(p, before, before + delta);
        return m;
    }

    /** Notifikasi hanya saat stok melewati batas minimum dari atas ke bawah. */
    private notifyIfLow(p: ProductRow, before: number, after: number) {
        if (p.min_stock > 0 && before > p.min_stock && after <= p.min_stock) {
            this.notify(
                this.usersWithRole('purchasing', 'admin'),
                'low_stock',
                'Stok menipis',
                `${p.name} tersisa ${after} ${p.unit} (batas minimum ${p.min_stock}).`,
                'products.show',
                {
                    product: p.id,
                },
            );
        }
    }

    /**
     * Padanan DB::transaction: bila ada error, semua perubahan dibatalkan
     * (data dikembalikan ke salinan sebelum fungsi dijalankan).
     */
    transaction<T>(fn: () => T): T {
        const backup = JSON.stringify(this.db);
        try {
            return fn();
        } catch (e) {
            Object.assign(this.db, JSON.parse(backup));
            throw e;
        }
    }

    /** Gabungkan baris barang yang sama dalam satu dokumen. */
    private merge(items: { product_id: number; quantity: number }[]) {
        const map = new Map<number, number>();
        for (const l of items) map.set(l.product_id, (map.get(l.product_id) ?? 0) + l.quantity);
        return [...map.entries()].map(([id, qty]) => ({ product: this.product(id), qty }));
    }

    // ------------------------------------------------------------ StockDocumentService
    createIssue(data: { warehouse_id: number; recipient: string; purpose: string | null; items: { product_id: number; quantity: number }[] }, user: UserRow) {
        return this.transaction(() => {
            const w = this.warehouse(data.warehouse_id);
            const issue = {
                id: this.id(),
                number: this.nextNumber('BKB', this.db.issues),
                warehouse_id: w.id,
                recipient: data.recipient,
                purpose: data.purpose,
                user_id: user.id,
                issued_at: Date.now(),
            };
            this.db.issues.push(issue);
            for (const { product, qty } of this.merge(data.items)) {
                const m = this.issue(product, w, qty, issue.number, user);
                this.db.issue_items.push({ id: this.id(), stock_issue_id: issue.id, product_id: product.id, quantity: qty, unit_cost: m.unit_cost });
            }
            return issue;
        });
    }

    createTransfer(
        data: { from_warehouse_id: number; to_warehouse_id: number; notes: string | null; items: { product_id: number; quantity: number }[] },
        user: UserRow,
    ) {
        if (data.from_warehouse_id === data.to_warehouse_id) throw new DomainError('to_warehouse_id', 'Gudang tujuan harus berbeda dengan gudang asal.');
        return this.transaction(() => {
            const from = this.warehouse(data.from_warehouse_id);
            const to = this.warehouse(data.to_warehouse_id);
            const t = {
                id: this.id(),
                number: this.nextNumber('TRF', this.db.transfers),
                from_warehouse_id: from.id,
                to_warehouse_id: to.id,
                notes: data.notes,
                user_id: user.id,
                transferred_at: Date.now(),
            };
            this.db.transfers.push(t);
            for (const { product, qty } of this.merge(data.items)) {
                this.transfer(product, from, to, qty, t.number, user);
                this.db.transfer_items.push({ id: this.id(), stock_transfer_id: t.id, product_id: product.id, quantity: qty });
            }
            return t;
        });
    }

    // ------------------------------------------------------------ PurchaseOrderService
    private setItems(po: PoRow, items: { product_id: number; quantity: number; unit_cost: number }[]) {
        this.db.po_items = this.db.po_items.filter((i) => i.purchase_order_id !== po.id);
        let total = 0;
        for (const l of items) {
            this.db.po_items.push({
                id: this.id(),
                purchase_order_id: po.id,
                product_id: l.product_id,
                quantity: l.quantity,
                received_quantity: 0,
                unit_cost: l.unit_cost,
            });
            total += l.quantity * l.unit_cost;
        }
        po.total = round2(total);
    }

    createPo(
        data: {
            supplier_id: number;
            warehouse_id: number;
            order_date: string;
            expected_date: string | null;
            notes: string | null;
            items: { product_id: number; quantity: number; unit_cost: number }[];
        },
        user: UserRow,
    ) {
        const lead = this.db.suppliers.find((s) => s.id === data.supplier_id)?.lead_time_days ?? 0;
        const po: PoRow = {
            id: this.id(),
            number: this.nextNumber('PO', this.db.purchase_orders),
            supplier_id: data.supplier_id,
            warehouse_id: data.warehouse_id,
            status: 'draft',
            order_date: data.order_date,
            expected_date: data.expected_date || addDays(todayWib(), lead),
            notes: data.notes,
            total: 0,
            created_by: user.id,
            approved_by: null,
            submitted_at: null,
            approved_at: null,
            created_at: Date.now(),
        };
        this.db.purchase_orders.push(po);
        this.setItems(po, data.items);
        return po;
    }

    updatePo(po: PoRow, data: Parameters<Inventory['createPo']>[0]) {
        if (po.status !== 'draft') throw new DomainError('status', 'PO hanya bisa diubah saat masih draf.');
        Object.assign(po, {
            supplier_id: data.supplier_id,
            warehouse_id: data.warehouse_id,
            order_date: data.order_date,
            expected_date: data.expected_date || null,
            notes: data.notes,
        });
        this.setItems(po, data.items);
    }

    private transitionPo(po: PoRow, to: PoStatus) {
        if (!PO_TRANSITIONS[po.status].includes(to)) {
            throw new DomainError('status', `PO berstatus ${PO_LABEL[po.status]} tidak bisa diubah menjadi ${PO_LABEL[to]}.`);
        }
        po.status = to;
    }
    private notifyCreator(po: PoRow, kind: string, title: string, message: string) {
        if (this.db.users.find((u) => u.id === po.created_by && u.is_active))
            this.notify([po.created_by], kind, title, message, 'purchase-orders.show', { purchase_order: po.id });
    }

    submitPo(po: PoRow, user: UserRow) {
        this.transitionPo(po, 'submitted');
        po.submitted_at = Date.now();
        this.notify(
            this.usersWithRole('admin').filter((id) => id !== user.id),
            'po_submitted',
            'PO menunggu persetujuan',
            `${po.number} dari ${user.name} senilai ${rupiah(po.total)}.`,
            'purchase-orders.show',
            { purchase_order: po.id },
        );
    }
    approvePo(po: PoRow, approver: UserRow) {
        if (po.created_by === approver.id) throw new DomainError('status', 'PO tidak boleh disetujui oleh pembuatnya sendiri.');
        this.transitionPo(po, 'approved');
        po.approved_by = approver.id;
        po.approved_at = Date.now();
        this.notifyCreator(po, 'po_approved', 'PO disetujui', `${po.number} disetujui oleh ${approver.name} dan siap dikirim ke pemasok.`);
    }
    rejectPo(po: PoRow, approver: UserRow, reason: string) {
        this.transitionPo(po, 'draft');
        po.submitted_at = null;
        this.notifyCreator(po, 'po_rejected', 'PO dikembalikan', `${po.number} dikembalikan oleh ${approver.name}: ${reason}`);
    }
    cancelPo(po: PoRow) {
        this.transitionPo(po, 'cancelled');
    }

    receivePo(po: PoRow, quantities: Record<number, number>, deliveryNote: string | null, notes: string | null, user: UserRow) {
        return this.transaction(() => {
            if (!canReceive(po.status)) throw new DomainError('items', 'Barang hanya bisa diterima untuk PO yang sudah disetujui.');
            const items = this.db.po_items.filter((i) => i.purchase_order_id === po.id);
            const lines = items.filter((i) => (quantities[i.id] ?? 0) > 0);
            if (!lines.length) throw new DomainError('items', 'Isi jumlah diterima minimal untuk satu barang.');
            for (const i of lines) {
                const remaining = i.quantity - i.received_quantity;
                if (quantities[i.id] > remaining) {
                    const p = this.product(i.product_id);
                    throw new DomainError('items', `Jumlah ${p.name} melebihi sisa pesanan (${remaining} ${p.unit}).`);
                }
            }
            const w = this.warehouse(po.warehouse_id);
            const receipt = {
                id: this.id(),
                number: this.nextNumber('BPB', this.db.receipts),
                purchase_order_id: po.id,
                warehouse_id: w.id,
                delivery_note: deliveryNote,
                notes,
                user_id: user.id,
                received_at: Date.now(),
            };
            this.db.receipts.push(receipt);
            for (const i of lines) {
                const qty = quantities[i.id];
                this.db.receipt_items.push({
                    id: this.id(),
                    goods_receipt_id: receipt.id,
                    purchase_order_item_id: i.id,
                    product_id: i.product_id,
                    quantity: qty,
                    unit_cost: i.unit_cost,
                });
                i.received_quantity += qty;
                this.receive(this.product(i.product_id), w, qty, i.unit_cost, receipt.number, user);
            }
            const complete = items.every((i) => i.received_quantity >= i.quantity);
            this.transitionPo(po, complete ? 'received' : 'partially_received');
            this.notifyCreator(
                po,
                'po_received',
                complete ? 'Barang diterima lengkap' : 'Barang diterima sebagian',
                `${receipt.number} untuk ${po.number} dicatat di ${w.name}.`,
            );
            return receipt;
        });
    }

    /** Saran isi PO dari barang menipis milik pemasok tertentu (jumlah yang sudah dipesan ikut dihitung). */
    suggestionsFor(supplierId: number) {
        const open: PoStatus[] = ['draft', ...PO_OPEN];
        const onOrder = (productId: number) =>
            this.db.po_items
                .filter((i) => i.product_id === productId && open.includes(this.db.purchase_orders.find((po) => po.id === i.purchase_order_id)!.status))
                .reduce((s, i) => s + i.quantity - i.received_quantity, 0);
        return this.db.products
            .filter((p) => p.supplier_id === supplierId && this.isLow(p))
            .sort((a, b) => a.name.localeCompare(b.name))
            .map((p) => ({ p, expected: this.totalStock(p.id) + onOrder(p.id) }))
            .filter(({ p, expected }) => expected <= p.min_stock)
            .map(({ p, expected }) => ({ product_id: p.id, quantity: this.suggestedQty(p, expected), unit_cost: Math.round(p.avg_cost) }));
    }

    // ------------------------------------------------------------ StockOpnameService
    startOpname(warehouseId: number, categoryId: number | null, notes: string | null, user: UserRow) {
        const w = this.warehouse(warehouseId);
        if (this.db.opnames.some((o) => o.warehouse_id === w.id && (o.status === 'counting' || o.status === 'submitted'))) {
            throw new DomainError('warehouse_id', `Masih ada stock opname yang belum selesai di ${w.name}.`);
        }
        const products = this.db.products
            .filter((p) => p.is_active && (!categoryId || p.category_id === categoryId))
            .sort((a, b) => a.name.localeCompare(b.name));
        if (!products.length) throw new DomainError('category_id', 'Tidak ada barang aktif untuk dihitung.');
        const o = {
            id: this.id(),
            number: this.nextNumber('SOP', this.db.opnames),
            warehouse_id: w.id,
            status: 'counting' as const,
            notes,
            created_by: user.id,
            posted_by: null,
            created_at: Date.now(),
            submitted_at: null,
            posted_at: null,
        };
        this.db.opnames.push(o);
        for (const p of products) {
            this.db.opname_items.push({
                id: this.id(),
                stock_opname_id: o.id,
                product_id: p.id,
                system_quantity: this.qtyAt(p.id, w.id),
                counted_quantity: null,
            });
        }
        return o;
    }

    private opname(id: number) {
        const o = this.db.opnames.find((x) => x.id === id);
        if (!o) throw new DomainError('status', 'Stock opname tidak ditemukan.');
        return o;
    }
    private ensureOpname(id: number, status: string, message: string) {
        const o = this.opname(id);
        if (o.status !== status) throw new DomainError('status', message);
        return o;
    }

    saveCounts(id: number, counts: Record<number, number | null>) {
        this.ensureOpname(id, 'counting', 'Hasil hitung hanya bisa diubah saat status Sedang Dihitung.');
        for (const item of this.db.opname_items.filter((i) => i.stock_opname_id === id && i.id in counts)) {
            const v = counts[item.id];
            item.counted_quantity = v === null || (v as unknown) === '' ? null : Number(v);
        }
    }
    submitOpname(id: number) {
        const o = this.ensureOpname(id, 'counting', 'Stock opname ini sudah dikirim.');
        if (this.db.opname_items.some((i) => i.stock_opname_id === id && i.counted_quantity === null))
            throw new DomainError('counts', 'Masih ada barang yang belum dihitung.');
        o.status = 'submitted';
        o.submitted_at = Date.now();
    }
    reopenOpname(id: number) {
        const o = this.ensureOpname(id, 'submitted', 'Hanya opname yang menunggu posting yang bisa dikembalikan.');
        o.status = 'counting';
        o.submitted_at = null;
    }
    /** Bukukan selisih terhadap stok saat posting. Mengembalikan jumlah barang yang disesuaikan. */
    postOpname(id: number, user: UserRow) {
        const o = this.ensureOpname(id, 'submitted', 'Hanya opname yang menunggu posting yang bisa diposting.');
        return this.transaction(() => {
            const w = this.warehouse(o.warehouse_id);
            let adjusted = 0;
            for (const item of this.db.opname_items.filter((i) => i.stock_opname_id === id)) {
                item.system_quantity = this.qtyAt(item.product_id, w.id);
                if (this.adjustTo(this.product(item.product_id), w, item.counted_quantity ?? 0, o.number, user)) adjusted++;
            }
            o.status = 'posted';
            o.posted_by = user.id;
            o.posted_at = Date.now();
            return adjusted;
        });
    }
    cancelOpname(id: number) {
        const o = this.opname(id);
        if (o.status !== 'counting' && o.status !== 'submitted') throw new DomainError('status', 'Stock opname ini sudah final.');
        o.status = 'cancelled';
    }
}
