<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, Plus, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { route } from 'ziggy-js';

interface TransferRow {
    id: number;
    number: string;
    from: string;
    to: string;
    notes: string | null;
    items_count: number;
    total_quantity: number;
    user: string;
    transferred_at: string;
}

const props = defineProps<{ transfers: Paginated<TransferRow>; filters: { q: string }; canCreate: boolean }>();

const q = ref(props.filters.q);
let timer: ReturnType<typeof setTimeout>;
watch(q, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('transfers.index'), { q: value }, { preserveState: true, replace: true }), 300);
});
</script>

<template>
    <Head title="Transfer Gudang" />
    <PageHeader title="Transfer Gudang" subtitle="Perpindahan barang antargudang. Total stok perusahaan tidak berubah.">
        <Link v-if="canCreate" :href="route('transfers.create')" class="btn-primary"><Plus class="h-4 w-4" /> Transfer baru</Link>
    </PageHeader>

    <Card flush>
        <div class="border-b border-slate-100 p-4">
            <div class="relative max-w-sm">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="q" type="search" class="input pl-9" placeholder="Cari nomor transfer…" aria-label="Cari transfer" />
            </div>
        </div>
        <div v-if="transfers.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Tanggal</th>
                        <th>Rute</th>
                        <th class="text-right">Barang</th>
                        <th class="text-right">Total unit</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in transfers.data" :key="t.id">
                        <td>
                            <Link :href="route('transfers.show', t.id)" class="font-mono text-sm font-medium hover:text-brand-600">{{ t.number }}</Link>
                            <span class="block text-xs text-slate-500">{{ t.user }}</span>
                        </td>
                        <td class="text-sm whitespace-nowrap">{{ formatDateTime(t.transferred_at) }}</td>
                        <td class="whitespace-nowrap">{{ t.from }} <ArrowRight class="inline h-3.5 w-3.5 text-slate-400" /> {{ t.to }}</td>
                        <td class="text-right tabular-nums">{{ t.items_count }}</td>
                        <td class="text-right tabular-nums">{{ formatNumber(t.total_quantity) }}</td>
                        <td class="text-sm text-slate-600">{{ t.notes }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Belum ada transfer" />
        <Pagination :links="transfers.links" :from="transfers.from" :to="transfers.to" :total="transfers.total" />
    </Card>
</template>
