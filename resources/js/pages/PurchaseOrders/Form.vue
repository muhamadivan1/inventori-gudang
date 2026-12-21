<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import LineItemsEditor from '@/components/LineItemsEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { LineItem, ProductOption, SupplierOption, WarehouseOption } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Sparkles } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';

interface OrderInput {
    id: number;
    number: string;
    supplier_id: number;
    warehouse_id: number;
    order_date: string;
    expected_date: string | null;
    notes: string | null;
    items: LineItem[];
}

const props = defineProps<{
    order: OrderInput | null;
    suppliers: SupplierOption[];
    warehouses: WarehouseOption[];
    products: ProductOption[];
    // Hanya terisi setelah partial reload "Isi dari stok menipis"
    suggestions?: { product_id: number; quantity: number; unit_cost: number }[];
}>();

// Tanggal hari ini di WIB (bukan UTC) agar tidak bergeser saat dibuka malam hari
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());
const initialSupplier = Number(new URLSearchParams(window.location.search).get('supplier')) || null;

const form = useForm({
    supplier_id: props.order?.supplier_id ?? initialSupplier,
    warehouse_id: props.order?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    order_date: props.order?.order_date ?? today,
    expected_date: props.order?.expected_date ?? '',
    notes: props.order?.notes ?? '',
    items: (props.order?.items ?? []) as LineItem[],
    and_submit: false,
});

// Barang yang ditawarkan: pemasok utamanya sama dengan pemasok PO (bisa ditampilkan semua bila perlu)
const showAll = ref(false);
const productChoices = computed(() => (showAll.value || !form.supplier_id ? props.products : props.products.filter((p) => p.supplier_id === form.supplier_id)));

// Perkiraan tiba otomatis dari lama pengiriman pemasok (masih bisa diubah)
watch(
    () => [form.supplier_id, form.order_date],
    () => {
        const s = props.suppliers.find((x) => x.id === form.supplier_id);
        if (!s || !form.order_date || props.order) return;
        const d = new Date(`${form.order_date}T12:00:00`);
        d.setDate(d.getDate() + s.lead_time_days);
        form.expected_date = d.toISOString().slice(0, 10);
    },
    { immediate: true },
);

const loadingSuggestions = ref(false);
const suggestionInfo = ref('');
function fillFromLowStock() {
    if (!form.supplier_id) return;
    loadingSuggestions.value = true;
    router.reload({
        only: ['suggestions'],
        data: { supplier: form.supplier_id },
        onSuccess: () => {
            const added = (props.suggestions ?? []).filter((s) => !form.items.some((i) => i.product_id === s.product_id));
            form.items.push(...added.map((s) => ({ ...s })));
            suggestionInfo.value = added.length ? `${added.length} barang stok menipis ditambahkan.` : 'Tidak ada barang menipis dari pemasok ini.';
        },
        onFinish: () => (loadingSuggestions.value = false),
    });
}

function save(submit: boolean) {
    form.and_submit = submit;
    if (props.order) form.put(route('purchase-orders.update', props.order.id));
    else form.post(route('purchase-orders.store'));
}
</script>

<template>
    <Head :title="order ? `Ubah ${order.number}` : 'Buat PO'" />
    <PageHeader
        :title="order ? `Ubah ${order.number}` : 'Buat purchase order'"
        subtitle="Simpan sebagai draf atau langsung ajukan ke manajer untuk disetujui."
    />

    <form @submit.prevent="save(false)">
        <Card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <FormField label="Pemasok" for="supplier" :error="form.errors.supplier_id">
                    <select id="supplier" v-model="form.supplier_id" class="input" required>
                        <option :value="null" disabled>Pilih pemasok…</option>
                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </FormField>
                <FormField label="Gudang tujuan" for="warehouse" :error="form.errors.warehouse_id">
                    <select id="warehouse" v-model="form.warehouse_id" class="input" required>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                    </select>
                </FormField>
                <FormField label="Tanggal PO" for="order_date" :error="form.errors.order_date">
                    <input id="order_date" v-model="form.order_date" type="date" class="input" required />
                </FormField>
                <FormField label="Perkiraan tiba" for="expected" :error="form.errors.expected_date">
                    <input id="expected" v-model="form.expected_date" type="date" class="input" />
                </FormField>
                <div class="sm:col-span-2 lg:col-span-4">
                    <FormField label="Catatan untuk pemasok / manajer" for="notes" :error="form.errors.notes">
                        <textarea id="notes" v-model="form.notes" rows="2" class="input" maxlength="1000" />
                    </FormField>
                </div>
            </div>
        </Card>

        <Card title="Daftar barang" class="mt-6">
            <template #action>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-1.5 text-xs text-slate-600">
                        <input v-model="showAll" type="checkbox" class="rounded border-slate-300" /> Tampilkan barang pemasok lain
                    </label>
                    <button type="button" class="btn-secondary py-1.5" :disabled="!form.supplier_id || loadingSuggestions" @click="fillFromLowStock">
                        <Sparkles class="h-4 w-4" /> Isi dari stok menipis
                    </button>
                </div>
            </template>
            <p v-if="suggestionInfo" class="mb-3 text-sm text-slate-600" role="status">{{ suggestionInfo }}</p>
            <LineItemsEditor v-model="form.items" :products="productChoices" with-cost :errors="form.errors as Record<string, string>" />
        </Card>

        <div class="mt-6 flex flex-wrap gap-2">
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save(true)">Simpan &amp; ajukan</button>
            <button type="submit" class="btn-secondary" :disabled="form.processing">Simpan draf</button>
            <Link :href="order ? route('purchase-orders.show', order.id) : route('purchase-orders.index')" class="btn-secondary">Batal</Link>
        </div>
    </form>
</template>
