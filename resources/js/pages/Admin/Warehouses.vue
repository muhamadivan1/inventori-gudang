<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatNumber, formatRupiah } from '@/lib/format';
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

interface WarehouseRow {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_active: boolean;
    product_count: number;
    total_quantity: number;
    value: number;
}

defineProps<{ warehouses: WarehouseRow[] }>();

const editing = ref<WarehouseRow | null>(null);
const open = ref(false);
const form = useForm({ code: '', name: '', address: '', is_active: true });

function openForm(w: WarehouseRow | null) {
    editing.value = w;
    form.clearErrors();
    form.defaults(w ? { code: w.code, name: w.name, address: w.address ?? '', is_active: w.is_active } : { code: '', name: '', address: '', is_active: true });
    form.reset();
    open.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('admin.warehouses.update', editing.value.id), options);
    else form.post(route('admin.warehouses.store'), options);
}
</script>

<template>
    <Head title="Gudang" />
    <PageHeader title="Gudang" subtitle="Lokasi penyimpanan barang. Gudang yang masih berisi barang tidak bisa dinonaktifkan.">
        <button type="button" class="btn-primary" @click="openForm(null)"><Plus class="h-4 w-4" /> Gudang baru</button>
    </PageHeader>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <Card v-for="w in warehouses" :key="w.id" :class="{ 'opacity-60': !w.is_active }">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="font-semibold">{{ w.name }}</p>
                    <p class="text-xs text-slate-500">{{ w.code }}<span v-if="!w.is_active"> · nonaktif</span></p>
                </div>
                <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100" :aria-label="`Ubah ${w.name}`" @click="openForm(w)">
                    <Pencil class="h-4 w-4" />
                </button>
            </div>
            <p class="mt-2 text-sm text-slate-500">{{ w.address ?? '-' }}</p>
            <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-lg bg-slate-50 p-2">
                    <dt class="text-[11px] text-slate-500">SKU</dt>
                    <dd class="font-semibold tabular-nums">{{ w.product_count }}</dd>
                </div>
                <div class="rounded-lg bg-slate-50 p-2">
                    <dt class="text-[11px] text-slate-500">Unit</dt>
                    <dd class="font-semibold tabular-nums">{{ formatNumber(w.total_quantity) }}</dd>
                </div>
                <div class="rounded-lg bg-slate-50 p-2">
                    <dt class="text-[11px] text-slate-500">Nilai</dt>
                    <dd class="text-xs font-semibold tabular-nums">{{ formatRupiah(w.value) }}</dd>
                </div>
            </dl>
        </Card>
    </div>

    <Modal :show="open" :title="editing ? 'Ubah gudang' : 'Gudang baru'" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid grid-cols-3 gap-4">
                <FormField label="Kode" for="w-code" :error="form.errors.code">
                    <input id="w-code" v-model="form.code" class="input font-mono uppercase" maxlength="10" required />
                </FormField>
                <div class="col-span-2">
                    <FormField label="Nama gudang" for="w-name" :error="form.errors.name">
                        <input id="w-name" v-model="form.name" class="input" required />
                    </FormField>
                </div>
            </div>
            <FormField label="Alamat" for="w-address" :error="form.errors.address">
                <input id="w-address" v-model="form.address" class="input" />
            </FormField>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Gudang aktif</label
            >
            <p v-if="form.errors.is_active" class="text-sm text-red-600" role="alert">{{ form.errors.is_active }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>
