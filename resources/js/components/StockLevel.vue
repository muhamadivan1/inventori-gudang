<script setup lang="ts">
import { formatNumber } from '@/lib/format';
import { computed } from 'vue';

/**
 * Angka stok dengan penanda warna: merah bila habis, kuning bila di bawah/sama dengan minimum.
 */
const props = defineProps<{ quantity: number; min?: number; unit?: string }>();

const state = computed(() => {
    if (props.quantity <= 0) return 'empty';
    if (props.min && props.quantity <= props.min) return 'low';
    return 'ok';
});
</script>

<template>
    <span
        class="font-medium tabular-nums"
        :class="{ 'text-red-600': state === 'empty', 'text-amber-600': state === 'low', 'text-ink': state === 'ok' }"
        :title="state === 'low' ? `Di bawah stok minimum (${min})` : undefined"
    >
        {{ formatNumber(quantity) }}<span v-if="unit" class="ml-1 text-xs font-normal text-slate-500">{{ unit }}</span>
    </span>
</template>
