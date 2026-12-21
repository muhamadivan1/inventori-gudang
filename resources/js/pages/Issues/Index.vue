<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { Paginated, WarehouseOption } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { reactive, watch } from 'vue';
import { route } from 'ziggy-js';

interface IssueRow {
    id: number;
    number: string;
    warehouse: string;
    recipient: string;
    purpose: string | null;
    items_count: number;
    total_quantity: number;
    user: string;
    issued_at: string;
}

const props = defineProps<{
    issues: Paginated<IssueRow>;
    filters: { q: string; warehouse: number | null };
    warehouses: WarehouseOption[];
    canCreate: boolean;
}>();

const form = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout>;
watch(
    () => ({ ...form }),
    (value, old) => {
        clearTimeout(timer);
        timer = setTimeout(() => router.get(route('issues.index'), value, { preserveState: true, replace: true }), value.q !== old.q ? 300 : 0);
    },
);
</script>

<template>
    <Head title="Pengeluaran Barang" />
    <PageHeader title="Pengeluaran Barang" subtitle="Bukti barang keluar (BKB) untuk pemakaian divisi, pesanan pelanggan, atau barang rusak.">
        <Link v-if="canCreate" :href="route('issues.create')" class="btn-primary"><Plus class="h-4 w-4" /> Barang keluar</Link>
    </PageHeader>

    <Card flush>
        <div class="flex flex-wrap gap-2 border-b border-slate-100 p-4">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="form.q" type="search" class="input pl-9" placeholder="Cari nomor atau penerima…" aria-label="Cari pengeluaran" />
            </div>
            <select v-model="form.warehouse" class="input w-auto" aria-label="Gudang">
                <option :value="null">Semua gudang</option>
                <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
            </select>
        </div>
        <div v-if="issues.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Tanggal</th>
                        <th>Gudang</th>
                        <th>Penerima</th>
                        <th class="text-right">Barang</th>
                        <th class="text-right">Total unit</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in issues.data" :key="i.id">
                        <td>
                            <Link :href="route('issues.show', i.id)" class="font-mono text-sm font-medium hover:text-brand-600">{{ i.number }}</Link>
                            <span class="block text-xs text-slate-500">{{ i.user }}</span>
                        </td>
                        <td class="text-sm whitespace-nowrap">{{ formatDateTime(i.issued_at) }}</td>
                        <td>{{ i.warehouse }}</td>
                        <td>
                            {{ i.recipient }}<span v-if="i.purpose" class="block text-xs text-slate-500">{{ i.purpose }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ i.items_count }}</td>
                        <td class="text-right tabular-nums">{{ formatNumber(i.total_quantity) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Belum ada pengeluaran" />
        <Pagination :links="issues.links" :from="issues.from" :to="issues.to" :total="issues.total" />
    </Card>
</template>
