<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatNumber, formatRupiah, formatRupiahShort, formatShortDay, formatSigned, timeAgo } from '@/lib/format';
import type { MovementType, SharedProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { BarElement, CategoryScale, Chart as ChartJS, Legend, LinearScale, Tooltip } from 'chart.js';
import { ClipboardCheck, ShoppingCart } from 'lucide-vue-next';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import { route } from 'ziggy-js';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

const props = defineProps<{
    stats: { inventory_value: number; active_products: number; low_stock: number; open_po: number; open_po_value: number };
    valueByWarehouse: { code: string; name: string; value: number }[];
    flow: { labels: string[]; in: number[]; out: number[] };
    lowStock: {
        id: number;
        sku: string;
        name: string;
        unit: string;
        total_stock: number;
        min_stock: number;
        suggested_qty: number;
        supplier: string | null;
        supplier_id: number | null;
    }[];
    recentMovements: {
        id: number;
        created_at: string;
        type: MovementType;
        type_label: string;
        product_id: number;
        product: string;
        unit: string;
        warehouse: string;
        quantity: number;
        reference: string;
    }[];
    tasks: { kind: 'po' | 'opname'; id: number; title: string; subtitle: string }[];
}>();

const user = computed(() => usePage<SharedProps>().props.auth.user!);
const canBuy = computed(() => user.value.role !== 'warehouse');

// Grafik batang: nilai barang masuk vs keluar per hari (30 hari)
const flowData = computed(() => ({
    labels: props.flow.labels.map(formatShortDay),
    datasets: [
        { label: 'Masuk (penerimaan)', data: props.flow.in, backgroundColor: '#2554e6', borderRadius: 3 },
        { label: 'Keluar (pengeluaran)', data: props.flow.out, backgroundColor: '#f59e0b', borderRadius: 3 },
    ],
}));
const flowOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false as const,
    plugins: {
        legend: { position: 'bottom' as const, labels: { boxWidth: 10, font: { size: 11 } } },
        tooltip: {
            callbacks: {
                label: (ctx: { dataset: { label?: string }; parsed: { y: number | null } }) => `${ctx.dataset.label}: ${formatRupiah(ctx.parsed.y ?? 0)}`,
            },
        },
    },
    scales: {
        y: { beginAtZero: true, ticks: { callback: (v: number | string) => formatRupiahShort(Number(v)) } },
        x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
    },
};
const maxWarehouse = computed(() => Math.max(1, ...props.valueByWarehouse.map((w) => w.value)));
const taskHref = (t: { kind: string; id: number }) => (t.kind === 'po' ? route('purchase-orders.show', t.id) : route('opnames.show', t.id));
</script>

<template>
    <Head title="Dashboard" />

    <div class="mb-6">
        <h1 class="text-xl font-semibold">Halo, {{ user.name.split(' ')[0] }}</h1>
        <p class="text-sm text-slate-500">{{ user.role_label }} · ringkasan persediaan semua gudang</p>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Nilai persediaan" :value="formatRupiahShort(stats.inventory_value)" :hint="formatRupiah(stats.inventory_value)" />
        <StatCard label="Barang aktif" :value="formatNumber(stats.active_products)" hint="SKU yang masih dijual/dipakai" :href="route('products.index')" />
        <StatCard
            label="Stok menipis"
            :value="stats.low_stock"
            :tone="stats.low_stock ? 'warning' : 'success'"
            hint="di bawah/sama dengan stok minimum"
            :href="route('products.index', { status: 'low' })"
        />
        <StatCard label="PO berjalan" :value="stats.open_po" :hint="formatRupiahShort(stats.open_po_value)" :href="route('purchase-orders.index')" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Arus barang 30 hari terakhir" class="lg:col-span-2">
            <div class="h-64"><Bar :data="flowData" :options="flowOptions" aria-label="Grafik nilai barang masuk dan keluar per hari" /></div>
        </Card>

        <Card title="Perlu ditindaklanjuti" flush>
            <ul v-if="tasks.length" class="divide-y divide-slate-100">
                <li v-for="t in tasks" :key="`${t.kind}-${t.id}`">
                    <Link :href="taskHref(t)" class="flex items-start gap-3 px-5 py-3 hover:bg-slate-50">
                        <component :is="t.kind === 'po' ? ShoppingCart : ClipboardCheck" class="mt-0.5 h-4 w-4 shrink-0 text-brand-600" />
                        <span class="min-w-0">
                            <span class="block text-sm font-medium">{{ t.title }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ t.subtitle }}</span>
                        </span>
                    </Link>
                </li>
            </ul>
            <EmptyState v-else title="Tidak ada tugas menunggu" text="Semua dokumen sudah diproses." />
        </Card>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <Card title="Stok menipis" flush class="lg:col-span-2">
            <template #action>
                <Link :href="route('products.index', { status: 'low' })" class="text-sm text-brand-600 hover:underline">Lihat semua</Link>
            </template>
            <div v-if="lowStock.length" class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right">Stok</th>
                            <th class="text-right">Minimum</th>
                            <th class="text-right">Saran pesan</th>
                            <th>Pemasok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in lowStock" :key="p.id">
                            <td>
                                <Link :href="route('products.show', p.id)" class="font-medium hover:text-brand-600">{{ p.name }}</Link>
                                <span class="block text-xs text-slate-500">{{ p.sku }}</span>
                            </td>
                            <td class="text-right font-medium text-amber-600 tabular-nums">{{ formatNumber(p.total_stock) }}</td>
                            <td class="text-right text-slate-500 tabular-nums">{{ formatNumber(p.min_stock) }}</td>
                            <td class="text-right tabular-nums">
                                {{ formatNumber(p.suggested_qty) }} <span class="text-xs text-slate-500">{{ p.unit }}</span>
                            </td>
                            <td class="text-sm">
                                <Link
                                    v-if="canBuy && p.supplier_id"
                                    :href="route('purchase-orders.create', { supplier: p.supplier_id })"
                                    class="text-brand-600 hover:underline"
                                    :title="`Buat PO ke ${p.supplier}`"
                                >
                                    {{ p.supplier }}
                                </Link>
                                <span v-else class="text-slate-500">{{ p.supplier ?? '-' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else title="Semua stok aman" text="Tidak ada barang di bawah stok minimum." />
        </Card>

        <Card title="Nilai per gudang">
            <ul class="space-y-4">
                <li v-for="w in valueByWarehouse" :key="w.code">
                    <div class="flex justify-between text-sm">
                        <span>{{ w.name }}</span>
                        <span class="font-medium tabular-nums">{{ formatRupiahShort(w.value) }}</span>
                    </div>
                    <div class="mt-1.5 h-2 rounded-full bg-slate-100">
                        <div class="h-2 rounded-full bg-brand-500" :style="{ width: `${(w.value / maxWarehouse) * 100}%` }" />
                    </div>
                </li>
            </ul>
        </Card>
    </div>

    <Card title="Pergerakan terbaru" flush class="mt-6">
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Jenis</th>
                        <th>Barang</th>
                        <th>Gudang</th>
                        <th class="text-right">Jumlah</th>
                        <th>Dokumen</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in recentMovements" :key="m.id">
                        <td class="text-sm whitespace-nowrap text-slate-500">{{ timeAgo(m.created_at) }}</td>
                        <td><StatusBadge :status="m.type" :label="m.type_label" /></td>
                        <td>
                            <Link :href="route('products.show', m.product_id)" class="hover:text-brand-600">{{ m.product }}</Link>
                        </td>
                        <td>{{ m.warehouse }}</td>
                        <td class="text-right font-medium whitespace-nowrap tabular-nums" :class="m.quantity < 0 ? 'text-orange-600' : 'text-emerald-600'">
                            {{ formatSigned(m.quantity) }} <span class="text-xs font-normal text-slate-500">{{ m.unit }}</span>
                        </td>
                        <td class="font-mono text-xs">{{ m.reference }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>
