<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDateTime, formatNumber } from '@/lib/format';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { route } from 'ziggy-js';

defineProps<{
    transfer: {
        id: number;
        number: string;
        notes: string | null;
        transferred_at: string;
        from: { code: string; name: string };
        to: { code: string; name: string };
        user: string;
        items: { product: { id: number; sku: string; name: string; unit: string }; quantity: number }[];
    };
}>();
</script>

<template>
    <Head :title="transfer.number" />
    <PageHeader :title="transfer.number" :subtitle="`${transfer.from.name} → ${transfer.to.name}`">
        <template #before>
            <Link :href="route('transfers.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink"
                ><ArrowLeft class="h-4 w-4" /> Transfer Gudang</Link
            >
        </template>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <Card flush class="lg:col-span-2">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th class="text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in transfer.items" :key="i.product.id">
                        <td>
                            <Link :href="route('products.show', i.product.id)" class="font-medium hover:text-brand-600">{{ i.product.name }}</Link>
                            <span class="block text-xs text-slate-500">{{ i.product.sku }}</span>
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatNumber(i.quantity) }} {{ i.product.unit }}</td>
                    </tr>
                </tbody>
            </table>
        </Card>
        <Card title="Detail">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Tanggal</dt>
                    <dd>{{ formatDateTime(transfer.transferred_at) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Dari</dt>
                    <dd class="text-right">{{ transfer.from.name }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Ke</dt>
                    <dd class="text-right">{{ transfer.to.name }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Petugas</dt>
                    <dd>{{ transfer.user }}</dd>
                </div>
            </dl>
            <p v-if="transfer.notes" class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">{{ transfer.notes }}</p>
        </Card>
    </div>
</template>
