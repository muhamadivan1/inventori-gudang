<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDateTime, formatNumber, formatRupiah, formatSigned } from '@/lib/format';
import type { OpnameStatus } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Check, RotateCcw, Search, Send, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

interface Item {
    id: number;
    product: { id: number; sku: string; name: string; unit: string };
    system_quantity: number;
    counted_quantity: number | null;
    difference: number | null;
    difference_value: number | null;
}

const props = defineProps<{
    opname: {
        id: number;
        number: string;
        notes: string | null;
        status: OpnameStatus;
        status_label: string;
        warehouse: { code: string; name: string };
        creator: string;
        poster: string | null;
        created_at: string;
        submitted_at: string | null;
        posted_at: string | null;
        items: Item[];
    };
    can: { count: boolean; post: boolean; cancel: boolean };
}>();

// Lembar hitung: nilai awal dari server, diubah langsung oleh staf gudang
const form = useForm({
    counts: Object.fromEntries(props.opname.items.map((i) => [i.id, i.counted_quantity])) as Record<number, number | null>,
    and_submit: false,
});

// Error dari server bisa memakai kunci di luar field form (mis. "status")
const errors = computed(() => form.errors as Record<string, string | undefined>);

const search = ref('');
const onlyDiff = ref(false);
const diffOf = (i: Item) => {
    const counted = form.counts[i.id];
    return counted === null || counted === undefined || (counted as unknown) === '' ? null : Number(counted) - i.system_quantity;
};
const rows = computed(() =>
    props.opname.items.filter((i) => {
        const q = search.value.toLowerCase();
        const match = !q || i.product.name.toLowerCase().includes(q) || i.product.sku.toLowerCase().includes(q);
        return match && (!onlyDiff.value || (diffOf(i) ?? 0) !== 0);
    }),
);
const counted = computed(() => props.opname.items.filter((i) => diffOf(i) !== null).length);
const withDiff = computed(() => props.opname.items.filter((i) => (diffOf(i) ?? 0) !== 0).length);
const diffValue = computed(() => props.opname.items.reduce((s, i) => s + (i.difference_value ?? 0), 0));

function save(submit: boolean) {
    form.and_submit = submit;
    form.put(route('opnames.counts', props.opname.id), { preserveScroll: true });
}
const action = (name: string, confirmText: string) => {
    if (window.confirm(confirmText)) router.post(route(name, props.opname.id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="opname.number" />
    <PageHeader :title="opname.number" :subtitle="`Stock opname ${opname.warehouse.name}`">
        <template #before>
            <Link :href="route('opnames.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink"
                ><ArrowLeft class="h-4 w-4" /> Stock Opname</Link
            >
        </template>
        <template v-if="can.count">
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="save(false)">Simpan hasil hitung</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save(true)"><Send class="h-4 w-4" /> Kirim ke manajer</button>
        </template>
        <template v-if="can.post">
            <button type="button" class="btn-secondary" @click="action('opnames.reopen', 'Kembalikan ke staf gudang untuk dihitung ulang?')">
                <RotateCcw class="h-4 w-4" /> Hitung ulang
            </button>
            <button type="button" class="btn-primary" @click="action('opnames.post', 'Posting selisih sebagai penyesuaian stok? Tindakan ini final.')">
                <Check class="h-4 w-4" /> Posting
            </button>
        </template>
        <button
            v-if="can.cancel"
            type="button"
            class="btn-secondary text-red-600"
            @click="action('opnames.cancel', 'Batalkan stock opname ini? Stok tidak akan berubah.')"
        >
            <X class="h-4 w-4" /> Batalkan
        </button>
    </PageHeader>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500">Status</p>
            <p class="mt-2"><StatusBadge :status="opname.status" :label="opname.status_label" /></p>
            <p class="mt-1 text-xs text-slate-500">oleh {{ opname.creator }}, {{ formatDateTime(opname.created_at) }}</p>
        </div>
        <StatCard label="Sudah dihitung" :value="`${counted} / ${opname.items.length}`" />
        <StatCard label="Barang berselisih" :value="withDiff" :tone="withDiff ? 'warning' : 'success'" />
        <StatCard
            label="Nilai selisih"
            :value="formatRupiah(diffValue)"
            :tone="diffValue < 0 ? 'danger' : 'default'"
            :hint="opname.status === 'posted' ? `Diposting ${opname.poster}` : 'berdasarkan hasil hitung tersimpan'"
        />
    </div>

    <p v-if="errors.counts || errors.status" class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        {{ errors.counts ?? errors.status }}
    </p>
    <p v-if="opname.status === 'submitted'" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        Hasil hitung dikirim {{ formatDateTime(opname.submitted_at) }}. Saat diposting, selisih dihitung terhadap stok sistem pada saat itu.
    </p>

    <Card flush class="mt-6">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="search" type="search" class="input pl-9" placeholder="Cari barang…" aria-label="Cari barang di lembar hitung" />
            </div>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="onlyDiff" type="checkbox" class="rounded border-slate-300" /> Hanya yang berselisih</label
            >
        </div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th class="text-right">Stok sistem</th>
                        <th class="w-36 text-right">Hitung fisik</th>
                        <th class="text-right">Selisih</th>
                        <th class="text-right">Nilai selisih</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in rows" :key="i.id" :class="{ 'bg-amber-50/50': (diffOf(i) ?? 0) !== 0 }">
                        <td>
                            <span class="font-medium">{{ i.product.name }}</span>
                            <span class="block text-xs text-slate-500">{{ i.product.sku }} · {{ i.product.unit }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ formatNumber(i.system_quantity) }}</td>
                        <td class="text-right">
                            <input
                                v-if="can.count"
                                v-model.number="form.counts[i.id]"
                                type="number"
                                min="0"
                                class="input text-right"
                                :aria-label="`Hitung fisik ${i.product.name}`"
                            />
                            <span v-else class="tabular-nums">{{ formatNumber(i.counted_quantity) }}</span>
                        </td>
                        <td
                            class="text-right font-medium tabular-nums"
                            :class="(diffOf(i) ?? 0) < 0 ? 'text-red-600' : (diffOf(i) ?? 0) > 0 ? 'text-emerald-600' : 'text-slate-400'"
                        >
                            {{ diffOf(i) === null ? '-' : formatSigned(diffOf(i)!) }}
                        </td>
                        <td class="text-right whitespace-nowrap text-slate-600 tabular-nums">
                            {{ i.difference_value ? formatRupiah(i.difference_value) : '-' }}
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td colspan="5" class="py-6 text-center text-sm text-slate-500">Tidak ada barang yang cocok.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
    <p v-if="opname.notes" class="mt-4 text-sm text-slate-600">Catatan: {{ opname.notes }}</p>
</template>
