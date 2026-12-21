<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import StockLevel from '@/components/StockLevel.vue';
import { formatDateTime, formatNumber, formatRupiah, formatSigned } from '@/lib/format';
import type { Movement, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Pencil } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    product: {
        id: number;
        sku: string;
        name: string;
        unit: string;
        min_stock: number;
        reorder_qty: number;
        description: string | null;
        is_active: boolean;
        avg_cost: number;
        category: string;
        supplier: string | null;
        total_stock: number;
        stock_value: number;
        on_order: number;
        is_low: boolean;
        suggested_qty: number;
    };
    stocks: { warehouse: { id: number; code: string; name: string }; quantity: number }[];
    movements: Paginated<Movement>;
    warehouseFilter: number | null;
    canManage: boolean;
}>();

// Filter kartu stok per gudang
const warehouse = ref(props.warehouseFilter);
watch(warehouse, (w) =>
    router.get(
        route('products.show', props.product.id),
        { warehouse: w },
        { preserveScroll: true, preserveState: true, only: ['movements', 'warehouseFilter'] },
    ),
);
</script>

<template>
    <Head :title="product.name" />
    <PageHeader :title="product.name" :subtitle="`${product.sku} · ${product.category} · satuan ${product.unit}`">
        <template #before>
            <Link :href="route('products.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink"
                ><ArrowLeft class="h-4 w-4" /> Barang & Stok</Link
            >
        </template>
        <Link v-if="canManage" :href="route('products.edit', product.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
    </PageHeader>

    <div v-if="product.is_low" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        Stok di bawah batas minimum ({{ formatNumber(product.min_stock) }} {{ product.unit }}). Saran pesan
        <strong>{{ formatNumber(product.suggested_qty) }} {{ product.unit }}</strong>
        <span v-if="product.on_order"> — sudah ada {{ formatNumber(product.on_order) }} {{ product.unit }} dalam PO yang belum datang.</span>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard
            label="Total stok"
            :value="`${formatNumber(product.total_stock)} ${product.unit}`"
            :tone="product.is_low ? 'warning' : 'default'"
            :hint="`Minimum ${product.min_stock}`"
        />
        <StatCard label="Harga pokok rata-rata" :value="formatRupiah(product.avg_cost)" hint="metode rata-rata bergerak" />
        <StatCard label="Nilai persediaan" :value="formatRupiah(product.stock_value)" />
        <StatCard label="Sedang dipesan" :value="`${formatNumber(product.on_order)} ${product.unit}`" hint="PO disetujui, belum diterima" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Stok per gudang" flush class="self-start">
            <ul class="divide-y divide-slate-100">
                <li v-for="s in stocks" :key="s.warehouse.id" class="flex items-center justify-between px-5 py-3">
                    <span>
                        <span class="block text-sm font-medium">{{ s.warehouse.name }}</span>
                        <span class="text-xs text-slate-500">{{ s.warehouse.code }}</span>
                    </span>
                    <StockLevel :quantity="s.quantity" :unit="product.unit" />
                </li>
            </ul>
            <dl class="space-y-2 border-t border-slate-100 px-5 py-4 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Pemasok utama</dt>
                    <dd class="text-right">{{ product.supplier ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Jumlah pesan ulang</dt>
                    <dd>{{ formatNumber(product.reorder_qty) }} {{ product.unit }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Status</dt>
                    <dd>{{ product.is_active ? 'Aktif' : 'Nonaktif' }}</dd>
                </div>
                <p v-if="product.description" class="pt-2 text-slate-600">{{ product.description }}</p>
            </dl>
        </Card>

        <Card title="Kartu stok" flush class="lg:col-span-2">
            <template #action>
                <select v-model="warehouse" class="input w-auto py-1" aria-label="Filter gudang">
                    <option :value="null">Semua gudang</option>
                    <option v-for="s in stocks" :key="s.warehouse.id" :value="s.warehouse.id">{{ s.warehouse.code }}</option>
                </select>
            </template>
            <div v-if="movements.data.length" class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Dokumen</th>
                            <th>Gudang</th>
                            <th class="text-right">Jumlah</th>
                            <th class="text-right">Saldo</th>
                            <th class="text-right">Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in movements.data" :key="m.id">
                            <td class="text-sm whitespace-nowrap text-slate-600">
                                {{ formatDateTime(m.created_at) }}
                                <span class="block text-xs text-slate-400">{{ m.user }}</span>
                            </td>
                            <td><StatusBadge :status="m.type" :label="m.type_label" /></td>
                            <td class="font-mono text-xs">{{ m.reference }}</td>
                            <td>{{ m.warehouse }}</td>
                            <td class="text-right font-medium tabular-nums" :class="m.quantity < 0 ? 'text-orange-600' : 'text-emerald-600'">
                                {{ formatSigned(m.quantity) }}
                            </td>
                            <td class="text-right tabular-nums">{{ formatNumber(m.balance_after) }}</td>
                            <td class="text-right whitespace-nowrap text-slate-500 tabular-nums">{{ formatRupiah(m.unit_cost) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else title="Belum ada pergerakan" text="Stok barang ini belum pernah masuk atau keluar." />
            <Pagination :links="movements.links" :from="movements.from" :to="movements.to" :total="movements.total" />
        </Card>
    </div>
</template>
