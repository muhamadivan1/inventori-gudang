<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StockLevel from '@/components/StockLevel.vue';
import { formatRupiah } from '@/lib/format';
import type { NamedOption, Paginated, WarehouseOption } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { reactive, watch } from 'vue';
import { route } from 'ziggy-js';

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    unit: string;
    category: string;
    min_stock: number;
    avg_cost: number;
    total_stock: number;
    is_low: boolean;
    is_active: boolean;
    stocks: Record<number, number>;
}

const props = defineProps<{
    products: Paginated<ProductRow>;
    filters: { q: string; category: number | null; status: string };
    warehouses: WarehouseOption[];
    categories: NamedOption[];
    canManage: boolean;
}>();

// Filter dikirim ulang ke server (debounce untuk kotak pencarian)
const form = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout>;
watch(
    () => ({ ...form }),
    (value, old) => {
        clearTimeout(timer);
        timer = setTimeout(() => router.get(route('products.index'), value, { preserveState: true, replace: true }), value.q !== old.q ? 300 : 0);
    },
);

const statuses = [
    { value: 'active', label: 'Aktif' },
    { value: 'low', label: 'Stok menipis' },
    { value: 'inactive', label: 'Nonaktif' },
    { value: 'all', label: 'Semua' },
];
</script>

<template>
    <Head title="Barang & Stok" />
    <PageHeader title="Barang & Stok" subtitle="Stok per gudang, harga pokok rata-rata, dan batas minimum.">
        <Link v-if="canManage" :href="route('products.create')" class="btn-primary"><Plus class="h-4 w-4" /> Barang baru</Link>
    </PageHeader>

    <Card flush>
        <div class="flex flex-wrap gap-2 border-b border-slate-100 p-4">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="form.q" type="search" class="input pl-9" placeholder="Cari nama atau SKU…" aria-label="Cari barang" />
            </div>
            <select v-model="form.category" class="input w-auto" aria-label="Kategori">
                <option :value="null">Semua kategori</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <select v-model="form.status" class="input w-auto" aria-label="Status">
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
        </div>

        <div v-if="products.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th>Kategori</th>
                        <th v-for="w in warehouses" :key="w.id" class="text-right" :title="w.name">{{ w.code }}</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Min.</th>
                        <th class="text-right">Harga pokok</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in products.data" :key="p.id" :class="{ 'opacity-60': !p.is_active }">
                        <td>
                            <Link :href="route('products.show', p.id)" class="font-medium hover:text-brand-600">{{ p.name }}</Link>
                            <span class="block text-xs text-slate-500"> {{ p.sku }} · {{ p.unit }}<span v-if="!p.is_active"> · nonaktif</span> </span>
                        </td>
                        <td class="text-sm text-slate-600">{{ p.category }}</td>
                        <td v-for="w in warehouses" :key="w.id" class="text-right tabular-nums">{{ p.stocks[w.id] ?? 0 }}</td>
                        <td class="text-right"><StockLevel :quantity="p.total_stock" :min="p.min_stock" /></td>
                        <td class="text-right text-slate-500 tabular-nums">{{ p.min_stock }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(p.avg_cost) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Barang tidak ditemukan" text="Coba ubah kata kunci atau filter." />
        <Pagination :links="products.links" :from="products.from" :to="products.to" :total="products.total" />
    </Card>
</template>
