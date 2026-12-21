<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDateTime, formatNumber, formatRupiah } from '@/lib/format';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    issue: {
        id: number;
        number: string;
        recipient: string;
        purpose: string | null;
        issued_at: string;
        warehouse: { code: string; name: string };
        user: string;
        items: { product: { id: number; sku: string; name: string; unit: string }; quantity: number; unit_cost: number; value: number }[];
    };
}>();

const total = computed(() => props.issue.items.reduce((s, i) => s + i.value, 0));
</script>

<template>
    <Head :title="issue.number" />
    <PageHeader :title="issue.number" :subtitle="`Barang keluar dari ${issue.warehouse.name}`">
        <template #before>
            <Link :href="route('issues.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink"
                ><ArrowLeft class="h-4 w-4" /> Pengeluaran Barang</Link
            >
        </template>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <Card flush class="lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right">Jumlah</th>
                            <th class="text-right">Harga pokok</th>
                            <th class="text-right">Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="i in issue.items" :key="i.product.id">
                            <td>
                                <Link :href="route('products.show', i.product.id)" class="font-medium hover:text-brand-600">{{ i.product.name }}</Link>
                                <span class="block text-xs text-slate-500">{{ i.product.sku }}</span>
                            </td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatNumber(i.quantity) }} {{ i.product.unit }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.unit_cost) }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.value) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-right font-medium">Total nilai</td>
                            <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ formatRupiah(total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </Card>
        <Card title="Detail">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Tanggal</dt>
                    <dd>{{ formatDateTime(issue.issued_at) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Gudang</dt>
                    <dd class="text-right">{{ issue.warehouse.name }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Penerima</dt>
                    <dd class="text-right">{{ issue.recipient }}</dd>
                </div>
                <div v-if="issue.purpose" class="flex justify-between gap-3">
                    <dt class="text-slate-500">Keperluan</dt>
                    <dd class="text-right">{{ issue.purpose }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Petugas</dt>
                    <dd>{{ issue.user }}</dd>
                </div>
            </dl>
        </Card>
    </div>
</template>
