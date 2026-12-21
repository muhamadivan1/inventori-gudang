<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import type { Option, Paginated, PoStatus, SupplierOption } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { reactive, watch } from 'vue';
import { route } from 'ziggy-js';

interface PoRow {
    id: number;
    number: string;
    status: PoStatus;
    status_label: string;
    supplier_name: string;
    warehouse_code: string;
    creator: string;
    order_date: string;
    expected_date: string | null;
    is_overdue: boolean;
    total: number;
    items_count: number;
}

const props = defineProps<{
    orders: Paginated<PoRow>;
    filters: { q: string; status: string; supplier: number | null };
    statuses: Option[];
    suppliers: SupplierOption[];
    canCreate: boolean;
}>();

const form = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout>;
watch(
    () => ({ ...form }),
    (value, old) => {
        clearTimeout(timer);
        timer = setTimeout(() => router.get(route('purchase-orders.index'), value, { preserveState: true, replace: true }), value.q !== old.q ? 300 : 0);
    },
);
</script>

<template>
    <Head title="Purchase Order" />
    <PageHeader title="Purchase Order" subtitle="Pemesanan barang ke pemasok: draf → persetujuan manajer → penerimaan di gudang.">
        <Link v-if="canCreate" :href="route('purchase-orders.create')" class="btn-primary"><Plus class="h-4 w-4" /> Buat PO</Link>
    </PageHeader>

    <Card flush>
        <div class="flex flex-wrap gap-2 border-b border-slate-100 p-4">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="form.q" type="search" class="input pl-9" placeholder="Cari nomor PO atau pemasok…" aria-label="Cari PO" />
            </div>
            <select v-model="form.status" class="input w-auto" aria-label="Status">
                <option value="open">Belum selesai</option>
                <option value="all">Semua status</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
            <select v-model="form.supplier" class="input w-auto" aria-label="Pemasok">
                <option :value="null">Semua pemasok</option>
                <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
        </div>

        <div v-if="orders.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Pemasok</th>
                        <th>Gudang</th>
                        <th>Tanggal</th>
                        <th>Perkiraan tiba</th>
                        <th>Status</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="po in orders.data" :key="po.id">
                        <td>
                            <Link :href="route('purchase-orders.show', po.id)" class="font-mono text-sm font-medium hover:text-brand-600">{{ po.number }}</Link>
                            <span class="block text-xs text-slate-500">{{ po.creator }} · {{ po.items_count }} barang</span>
                        </td>
                        <td>{{ po.supplier_name }}</td>
                        <td>{{ po.warehouse_code }}</td>
                        <td class="text-sm whitespace-nowrap">{{ formatDate(po.order_date) }}</td>
                        <td class="text-sm whitespace-nowrap" :class="po.is_overdue ? 'font-medium text-red-600' : ''">
                            {{ formatDate(po.expected_date) }}<span v-if="po.is_overdue" class="block text-xs">terlambat</span>
                        </td>
                        <td><StatusBadge :status="po.status" :label="po.status_label" /></td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(po.total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Tidak ada PO" text="Ubah filter atau buat PO baru." />
        <Pagination :links="orders.links" :from="orders.from" :to="orders.to" :total="orders.total" />
    </Card>
</template>
