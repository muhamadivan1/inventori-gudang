import LineItemsEditor from '@/components/LineItemsEditor.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import StockLevel from '@/components/StockLevel.vue';
import type { LineItem, ProductOption } from '@/types';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

const products: ProductOption[] = [
    { id: 1, sku: 'KRT-001', name: 'Kertas HVS A4', unit: 'rim', avg_cost: 46500, supplier_id: 1 },
    { id: 2, sku: 'ATK-001', name: 'Pulpen Gel', unit: 'box', avg_cost: 42000, supplier_id: 1 },
];

describe('StatusBadge', () => {
    it('menampilkan label dan menyimpan status untuk pengujian/penataan', () => {
        const w = mount(StatusBadge, { props: { status: 'partially_received', label: 'Diterima Sebagian' } });
        expect(w.text()).toBe('Diterima Sebagian');
        expect(w.attributes('data-status')).toBe('partially_received');
        expect(w.classes()).toContain('bg-violet-50');
    });
});

describe('StockLevel', () => {
    it('merah saat habis, kuning saat di bawah minimum', () => {
        expect(mount(StockLevel, { props: { quantity: 0, min: 10 } }).classes()).toContain('text-red-600');
        expect(mount(StockLevel, { props: { quantity: 8, min: 10 } }).classes()).toContain('text-amber-600');
        expect(mount(StockLevel, { props: { quantity: 30, min: 10 } }).classes()).toContain('text-ink');
    });
});

describe('LineItemsEditor', () => {
    it('menghitung subtotal dan total untuk PO', async () => {
        const items: LineItem[] = [
            { product_id: 1, quantity: 10, unit_cost: 46500 },
            { product_id: 2, quantity: 2, unit_cost: 42000 },
        ];
        const w = mount(LineItemsEditor, { props: { modelValue: items, products, withCost: true } });
        expect(w.find('tfoot').text()).toContain('Rp 549.000');
    });

    it('mengisi harga dengan harga pokok saat barang dipilih', async () => {
        const items: LineItem[] = [{ product_id: null, quantity: 1, unit_cost: 0 }];
        const w = mount(LineItemsEditor, { props: { modelValue: items, products, withCost: true } });
        await w.find('select').setValue(2);
        expect(items[0].unit_cost).toBe(42000);
    });

    it('memperingatkan bila jumlah melebihi stok tersedia', () => {
        const items: LineItem[] = [{ product_id: 1, quantity: 15 }];
        const w = mount(LineItemsEditor, { props: { modelValue: items, products, available: { 1: 12 } } });
        expect(w.text()).toContain('Melebihi stok');
        expect(w.text()).toContain('12');
    });

    it('menambah dan menghapus baris', async () => {
        const items = reactive<LineItem[]>([]); // reactive agar tampilan ikut berubah
        const w = mount(LineItemsEditor, { props: { modelValue: items, products } });
        await w.get('button.btn-secondary').trigger('click');
        expect(items).toHaveLength(1);
        await w.get('button[aria-label="Hapus baris 1"]').trigger('click');
        expect(items).toHaveLength(0);
    });

    it('menampilkan error validasi dari server per baris', () => {
        const w = mount(LineItemsEditor, {
            props: { modelValue: [{ product_id: 1, quantity: 0 }], products, errors: { 'items.0.quantity': 'Jumlah minimal 1.' } },
        });
        expect(w.text()).toContain('Jumlah minimal 1.');
    });
});
