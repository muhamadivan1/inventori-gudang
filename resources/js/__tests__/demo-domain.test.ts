/**
 * Port TypeScript aturan bisnis (mode demo) harus berperilaku sama dengan service PHP.
 * Kasus di sini sengaja meniru tes Pest di tests/Feature.
 */
import { DomainError, Inventory } from '@/demo/domain';
import type { DemoDb, UserRow } from '@/demo/types';
import { beforeEach, describe, expect, it } from 'vitest';

let inv: Inventory;
let user: UserRow;
let admin: UserRow;

function emptyDb(): DemoDb {
    return {
        users: [],
        warehouses: [
            { id: 1, code: 'BDG', name: 'Gudang Bandung', address: null, is_active: true },
            { id: 2, code: 'JKT', name: 'Gudang Jakarta', address: null, is_active: true },
        ],
        categories: [{ id: 1, name: 'Kertas' }],
        suppliers: [
            { id: 1, code: 'SUP', name: 'CV Kertas', contact_person: null, phone: null, email: null, address: null, lead_time_days: 4, is_active: true },
        ],
        products: [
            {
                id: 1,
                sku: 'KRT-001',
                name: 'Kertas HVS A4',
                category_id: 1,
                supplier_id: 1,
                unit: 'rim',
                min_stock: 20,
                reorder_qty: 50,
                avg_cost: 0,
                description: null,
                is_active: true,
            },
        ],
        stocks: [],
        purchase_orders: [],
        po_items: [],
        receipts: [],
        receipt_items: [],
        issues: [],
        issue_items: [],
        transfers: [],
        transfer_items: [],
        opnames: [],
        opname_items: [],
        movements: [],
        notifications: [],
        seq: 100,
        sessionUserId: null,
    };
}

beforeEach(() => {
    const db = emptyDb();
    user = { id: 1, name: 'Fajar', email: 'f@x.test', password: 'x', role: 'purchasing', department: null, phone: null, is_active: true };
    admin = { id: 2, name: 'Rina', email: 'r@x.test', password: 'x', role: 'admin', department: null, phone: null, is_active: true };
    db.users.push(user, admin);
    inv = new Inventory(db);
});

describe('stok', () => {
    it('menghitung harga pokok rata-rata bergerak dari total semua gudang', () => {
        const p = inv.product(1);
        inv.receive(p, inv.warehouse(1), 100, 40000, 'X', user);
        inv.receive(p, inv.warehouse(2), 50, 46000, 'X', user);
        expect(p.avg_cost).toBe(42000);
        expect(inv.totalStock(1)).toBe(150);
    });

    it('menolak pengeluaran melebihi stok dengan pesan yang sama seperti PHP dan membatalkan dokumen', () => {
        inv.receive(inv.product(1), inv.warehouse(1), 10, 40000, 'X', user);
        expect(() => inv.createIssue({ warehouse_id: 1, recipient: 'SDM', purpose: null, items: [{ product_id: 1, quantity: 11 }] }, user)).toThrowError(
            'Stok Kertas HVS A4 di Gudang Bandung tidak cukup. Tersedia 10 rim, diminta 11.',
        );
        expect(inv.qtyAt(1, 1)).toBe(10);
        expect(inv.db.issues).toHaveLength(0);
    });

    it('memberi notifikasi stok menipis hanya saat melewati batas', () => {
        inv.receive(inv.product(1), inv.warehouse(1), 25, 40000, 'X', user);
        inv.createIssue({ warehouse_id: 1, recipient: 'SDM', purpose: null, items: [{ product_id: 1, quantity: 7 }] }, user); // 18
        inv.createIssue({ warehouse_id: 1, recipient: 'SDM', purpose: null, items: [{ product_id: 1, quantity: 2 }] }, user); // 16
        const low = inv.db.notifications.filter((n) => n.data.kind === 'low_stock');
        expect(low.map((n) => n.user_id).sort()).toEqual([1, 2]); // pembelian & manajer, sekali saja
    });
});

describe('purchase order', () => {
    it('alur lengkap: buat, ajukan, setujui, terima sebagian lalu lengkap', () => {
        const po = inv.createPo(
            {
                supplier_id: 1,
                warehouse_id: 1,
                order_date: '2026-12-14',
                expected_date: null,
                notes: null,
                items: [{ product_id: 1, quantity: 100, unit_cost: 46500 }],
            },
            user,
        );
        expect(po.total).toBe(4650000);
        inv.submitPo(po, user);
        expect(() => inv.approvePo(po, user)).toThrow(DomainError);
        inv.approvePo(po, admin);
        const item = inv.db.po_items.find((i) => i.purchase_order_id === po.id)!;

        expect(() => inv.receivePo(po, { [item.id]: 101 }, null, null, user)).toThrowError('Jumlah Kertas HVS A4 melebihi sisa pesanan (100 rim).');
        inv.receivePo(po, { [item.id]: 60 }, 'SJ-1', null, user);
        expect(po.status).toBe('partially_received');
        inv.receivePo(po, { [item.id]: 40 }, 'SJ-2', null, user);
        expect(po.status).toBe('received');
        expect(inv.qtyAt(1, 1)).toBe(100);
        expect(inv.db.receipts.map((r) => r.number.slice(0, 4))).toEqual(['BPB-', 'BPB-']);
    });

    it('menyarankan barang menipis dengan harga dibulatkan', () => {
        inv.receive(inv.product(1), inv.warehouse(1), 15, 12488.89, 'X', user);
        expect(inv.suggestionsFor(1)).toEqual([{ product_id: 1, quantity: 50, unit_cost: 12489 }]);
    });
});

describe('stock opname', () => {
    it('memposting selisih terhadap stok saat posting', () => {
        inv.receive(inv.product(1), inv.warehouse(1), 40, 39500, 'X', user);
        const o = inv.startOpname(1, null, null, user);
        const item = inv.db.opname_items.find((i) => i.stock_opname_id === o.id)!;
        inv.saveCounts(o.id, { [item.id]: 37 });
        inv.submitOpname(o.id);
        inv.createIssue({ warehouse_id: 1, recipient: 'SDM', purpose: null, items: [{ product_id: 1, quantity: 5 }] }, user); // 35
        expect(inv.postOpname(o.id, admin)).toBe(1);
        expect(inv.qtyAt(1, 1)).toBe(37);
        expect(inv.db.movements.at(-1)!.quantity).toBe(2);
    });
});
