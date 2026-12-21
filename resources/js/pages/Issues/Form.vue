<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import LineItemsEditor from '@/components/LineItemsEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LineItem, ProductOption, StockMap, WarehouseOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ warehouses: WarehouseOption[]; products: ProductOption[]; stock: StockMap }>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? null,
    recipient: '',
    purpose: '',
    items: [{ product_id: null, quantity: 1 }] as LineItem[],
});

// Hanya tampilkan barang yang ada stoknya di gudang terpilih
const available = computed(() => (form.warehouse_id ? (props.stock[form.warehouse_id] ?? {}) : {}));
const choices = computed(() => props.products.filter((p) => (available.value[p.id] ?? 0) > 0 || form.items.some((i) => i.product_id === p.id)));
</script>

<template>
    <Head title="Barang keluar" />
    <PageHeader title="Barang keluar" subtitle="Stok langsung berkurang saat disimpan. Nilai keluar memakai harga pokok rata-rata." />

    <form @submit.prevent="form.post(route('issues.store'))">
        <Card>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label="Dari gudang" for="warehouse" :error="form.errors.warehouse_id">
                    <select id="warehouse" v-model="form.warehouse_id" class="input" required>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                    </select>
                </FormField>
                <FormField label="Penerima / divisi" for="recipient" :error="form.errors.recipient">
                    <input id="recipient" v-model="form.recipient" class="input" maxlength="100" required placeholder="Mis. Divisi Keuangan" />
                </FormField>
                <FormField label="Keperluan" for="purpose" :error="form.errors.purpose">
                    <input id="purpose" v-model="form.purpose" class="input" maxlength="255" placeholder="Mis. kebutuhan bulanan" />
                </FormField>
            </div>
        </Card>
        <Card title="Barang yang dikeluarkan" class="mt-6">
            <LineItemsEditor v-model="form.items" :products="choices" :available="available" :errors="form.errors as Record<string, string>" />
        </Card>
        <div class="mt-6 flex gap-2">
            <button type="submit" class="btn-primary" :disabled="form.processing">Simpan pengeluaran</button>
            <Link :href="route('issues.index')" class="btn-secondary">Batal</Link>
        </div>
    </form>
</template>
