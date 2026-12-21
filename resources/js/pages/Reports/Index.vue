<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatNumber, formatRupiah, formatSigned } from '@/lib/format';
import type { MovementType, WarehouseOption } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    filters: { from: string; to: string; warehouse: number | null };
    warehouses: WarehouseOption[];
    valuation: { total: number; byCategory: { category: string; items: number; quantity: number; value: number }[] };
    movementSummary: { type: MovementType; label: string; documents: number; quantity: number; value: number }[];
    topIssued: { id: number; sku: string; name: string; unit: string; quantity: number; value: number }[];
}>();

const form = reactive({ ...props.filters });
const apply = () => router.get(route('reports.index'), form, { preserveState: true, preserveScroll: true });

// Tautan unduh CSV memakai filter yang sedang aktif
const movementCsv = computed(() =>
    route('reports.movements', { from: props.filters.from, to: props.filters.to, warehouse: props.filters.warehouse ?? undefined }),
);
const valuationCsv = computed(() => route('reports.valuation', { warehouse: props.filters.warehouse ?? undefined }));
const maxCategory = computed(() => Math.max(1, ...props.valuation.byCategory.map((c) => c.value)));
</script>

<template>
    <Head title="Laporan" />
    <PageHeader title="Laporan persediaan" subtitle="Nilai persediaan saat ini dan rekap pergerakan stok per periode.">
        <a :href="valuationCsv" class="btn-secondary"><Download class="h-4 w-4" /> Nilai persediaan (CSV)</a>
        <a :href="movementCsv" class="btn-secondary"><Download class="h-4 w-4" /> Pergerakan stok (CSV)</a>
    </PageHeader>

    <Card>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
            <label class="text-sm">
                <span class="mb-1 block font-medium text-slate-700">Dari</span>
                <input v-model="form.from" type="date" class="input" />
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium text-slate-700">Sampai</span>
                <input v-model="form.to" type="date" class="input" />
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium text-slate-700">Gudang</span>
                <select v-model="form.warehouse" class="input">
                    <option :value="null">Semua gudang</option>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
            </label>
            <button type="submit" class="btn-primary">Terapkan</button>
        </form>
    </Card>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <Card title="Nilai persediaan per kategori">
            <template #action
                ><span class="text-sm font-semibold tabular-nums">{{ formatRupiah(valuation.total) }}</span></template
            >
            <ul v-if="valuation.byCategory.length" class="space-y-4">
                <li v-for="c in valuation.byCategory" :key="c.category">
                    <div class="flex justify-between gap-3 text-sm">
                        <span
                            >{{ c.category }} <span class="text-xs text-slate-500">· {{ c.items }} SKU</span></span
                        >
                        <span class="font-medium tabular-nums">{{ formatRupiah(c.value) }}</span>
                    </div>
                    <div class="mt-1.5 h-2 rounded-full bg-slate-100">
                        <div class="h-2 rounded-full bg-brand-500" :style="{ width: `${(c.value / maxCategory) * 100}%` }" />
                    </div>
                </li>
            </ul>
            <EmptyState v-else title="Tidak ada stok" />
        </Card>

        <Card title="Rekap pergerakan" flush>
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Jenis</th>
                        <th class="text-right">Dokumen</th>
                        <th class="text-right">Unit</th>
                        <th class="text-right">Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in movementSummary" :key="m.type">
                        <td><StatusBadge :status="m.type" :label="m.label" /></td>
                        <td class="text-right tabular-nums">{{ formatNumber(m.documents) }}</td>
                        <td class="text-right tabular-nums">{{ formatSigned(m.quantity) }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(m.value) }}</td>
                    </tr>
                </tbody>
            </table>
            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
                Nilai negatif berarti barang keluar. Transfer masuk dan keluar saling meniadakan.
            </p>
        </Card>
    </div>

    <Card title="10 barang paling banyak keluar (nilai)" flush class="mt-6">
        <div v-if="topIssued.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Barang</th>
                        <th class="text-right">Jumlah keluar</th>
                        <th class="text-right">Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(p, i) in topIssued" :key="p.id">
                        <td class="text-slate-400 tabular-nums">{{ i + 1 }}</td>
                        <td>
                            <Link :href="route('products.show', p.id)" class="font-medium hover:text-brand-600">{{ p.name }}</Link>
                            <span class="block text-xs text-slate-500">{{ p.sku }}</span>
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatNumber(p.quantity) }} {{ p.unit }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(p.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Tidak ada pengeluaran pada periode ini" />
    </Card>
</template>
