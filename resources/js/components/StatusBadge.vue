<script setup lang="ts">
import { computed } from 'vue';

/**
 * Badge status untuk PO, stock opname, dan jenis pergerakan stok.
 * Warna dipilih dari nilai status agar konsisten di semua halaman.
 */
const props = defineProps<{ status: string; label: string }>();

const tones: Record<string, string> = {
    // Purchase order
    draft: 'bg-slate-100 text-slate-700 ring-slate-200',
    submitted: 'bg-amber-50 text-amber-800 ring-amber-200',
    approved: 'bg-blue-50 text-blue-700 ring-blue-200',
    partially_received: 'bg-violet-50 text-violet-700 ring-violet-200',
    received: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    cancelled: 'bg-slate-50 text-slate-500 ring-slate-200 line-through',
    // Stock opname
    counting: 'bg-blue-50 text-blue-700 ring-blue-200',
    posted: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    // Pergerakan stok
    receipt: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    issue: 'bg-orange-50 text-orange-700 ring-orange-200',
    transfer_in: 'bg-sky-50 text-sky-700 ring-sky-200',
    transfer_out: 'bg-sky-50 text-sky-700 ring-sky-200',
    adjustment: 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-200',
};

const classes = computed(() => tones[props.status] ?? tones.draft);
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset"
        :class="classes"
        :data-status="status"
    >
        {{ label }}
    </span>
</template>
