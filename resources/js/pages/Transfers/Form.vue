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
    from_warehouse_id: props.warehouses[0]?.id ?? null,
    to_warehouse_id: props.warehouses[1]?.id ?? null,
    notes: '',
    items: [{ product_id: null, quantity: 1 }] as LineItem[],
});

const available = computed(() => (form.from_warehouse_id ? (props.stock[form.from_warehouse_id] ?? {}) : {}));
const choices = computed(() => props.products.filter((p) => (available.value[p.id] ?? 0) > 0 || form.items.some((i) => i.product_id === p.id)));
</script>

<template>
    <Head title="Transfer baru" />
    <PageHeader title="Transfer antargudang" subtitle="Stok gudang asal berkurang dan gudang tujuan bertambah saat disimpan." />

    <form @submit.prevent="form.post(route('transfers.store'))">
        <Card>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label="Dari gudang" for="from" :error="form.errors.from_warehouse_id">
                    <select id="from" v-model="form.from_warehouse_id" class="input" required>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                    </select>
                </FormField>
                <FormField label="Ke gudang" for="to" :error="form.errors.to_warehouse_id">
                    <select id="to" v-model="form.to_warehouse_id" class="input" required>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id" :disabled="w.id === form.from_warehouse_id">{{ w.name }}</option>
                    </select>
                </FormField>
                <FormField label="Catatan" for="notes" :error="form.errors.notes">
                    <input id="notes" v-model="form.notes" class="input" maxlength="500" placeholder="Mis. pengisian stok cabang" />
                </FormField>
            </div>
        </Card>
        <Card title="Barang yang dipindahkan" class="mt-6">
            <LineItemsEditor v-model="form.items" :products="choices" :available="available" :errors="form.errors as Record<string, string>" />
        </Card>
        <div class="mt-6 flex gap-2">
            <button type="submit" class="btn-primary" :disabled="form.processing">Simpan transfer</button>
            <Link :href="route('transfers.index')" class="btn-secondary">Batal</Link>
        </div>
    </form>
</template>
