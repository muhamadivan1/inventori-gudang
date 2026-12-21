<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { NamedOption, SupplierOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

interface ProductInput {
    id: number;
    sku: string;
    name: string;
    category_id: number;
    supplier_id: number | null;
    unit: string;
    min_stock: number;
    reorder_qty: number;
    description: string | null;
    is_active: boolean;
}

const props = defineProps<{ product: ProductInput | null; categories: NamedOption[]; suppliers: SupplierOption[]; units: string[] }>();

const form = useForm({
    sku: props.product?.sku ?? '',
    name: props.product?.name ?? '',
    category_id: props.product?.category_id ?? null,
    supplier_id: props.product?.supplier_id ?? null,
    unit: props.product?.unit ?? 'pcs',
    min_stock: props.product?.min_stock ?? 0,
    reorder_qty: props.product?.reorder_qty ?? 0,
    description: props.product?.description ?? '',
    is_active: props.product?.is_active ?? true,
});

const submit = () => (props.product ? form.put(route('products.update', props.product.id)) : form.post(route('products.store')));
</script>

<template>
    <Head :title="product ? `Ubah ${product.name}` : 'Barang baru'" />
    <PageHeader :title="product ? 'Ubah barang' : 'Barang baru'" subtitle="Stok tidak diisi di sini. Stok bertambah lewat penerimaan barang dari PO." />

    <Card class="max-w-3xl">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
            <FormField label="SKU" for="sku" :error="form.errors.sku" hint="Huruf besar, angka, dan tanda minus. Contoh: ATK-011">
                <input id="sku" v-model="form.sku" class="input font-mono uppercase" maxlength="30" required />
            </FormField>
            <FormField label="Nama barang" for="name" :error="form.errors.name">
                <input id="name" v-model="form.name" class="input" maxlength="150" required />
            </FormField>
            <FormField label="Kategori" for="category" :error="form.errors.category_id">
                <select id="category" v-model="form.category_id" class="input" required>
                    <option :value="null" disabled>Pilih kategori…</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </FormField>
            <FormField label="Pemasok utama" for="supplier" :error="form.errors.supplier_id" hint="Dipakai untuk menyusun PO dari daftar stok menipis.">
                <select id="supplier" v-model="form.supplier_id" class="input">
                    <option :value="null">Tidak ada</option>
                    <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
            </FormField>
            <FormField label="Satuan" for="unit" :error="form.errors.unit">
                <select id="unit" v-model="form.unit" class="input">
                    <option v-for="u in units" :key="u" :value="u">{{ u }}</option>
                </select>
            </FormField>
            <div class="grid grid-cols-2 gap-4">
                <FormField label="Stok minimum" for="min" :error="form.errors.min_stock" hint="Total semua gudang">
                    <input id="min" v-model.number="form.min_stock" type="number" min="0" class="input" />
                </FormField>
                <FormField label="Jumlah pesan ulang" for="reorder" :error="form.errors.reorder_qty">
                    <input id="reorder" v-model.number="form.reorder_qty" type="number" min="0" class="input" />
                </FormField>
            </div>
            <div class="sm:col-span-2">
                <FormField label="Keterangan" for="desc" :error="form.errors.description">
                    <textarea id="desc" v-model="form.description" rows="3" class="input" maxlength="1000" />
                </FormField>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Barang aktif (bisa dipesan dan dikeluarkan)
            </label>
            <div class="flex gap-2 sm:col-span-2">
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
                <Link :href="product ? route('products.show', product.id) : route('products.index')" class="btn-secondary">Batal</Link>
            </div>
        </form>
    </Card>
</template>
