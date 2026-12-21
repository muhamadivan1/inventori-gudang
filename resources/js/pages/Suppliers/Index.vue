<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import type { Paginated } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { route } from 'ziggy-js';

interface Supplier {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    lead_time_days: number;
    is_active: boolean;
    products_count: number;
    open_po_count: number;
}

const props = defineProps<{ suppliers: Paginated<Supplier>; filters: { q: string }; canManage: boolean }>();

const q = ref(props.filters.q);
let timer: ReturnType<typeof setTimeout>;
watch(q, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('suppliers.index'), { q: value }, { preserveState: true, replace: true }), 300);
});

// Satu modal untuk tambah & ubah
const editing = ref<Supplier | null>(null);
const open = ref(false);
const form = useForm({ code: '', name: '', contact_person: '', phone: '', email: '', address: '', lead_time_days: 3, is_active: true });

function openForm(s: Supplier | null) {
    editing.value = s;
    form.clearErrors();
    form.defaults(
        s
            ? {
                  code: s.code,
                  name: s.name,
                  contact_person: s.contact_person ?? '',
                  phone: s.phone ?? '',
                  email: s.email ?? '',
                  address: s.address ?? '',
                  lead_time_days: s.lead_time_days,
                  is_active: s.is_active,
              }
            : { code: '', name: '', contact_person: '', phone: '', email: '', address: '', lead_time_days: 3, is_active: true },
    );
    form.reset();
    open.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('suppliers.update', editing.value.id), options);
    else form.post(route('suppliers.store'), options);
}
</script>

<template>
    <Head title="Pemasok" />
    <PageHeader title="Pemasok" subtitle="Daftar pemasok, kontak, dan lama pengiriman rata-rata.">
        <button v-if="canManage" type="button" class="btn-primary" @click="openForm(null)"><Plus class="h-4 w-4" /> Pemasok baru</button>
    </PageHeader>

    <Card flush>
        <div class="border-b border-slate-100 p-4">
            <div class="relative max-w-sm">
                <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                <input v-model="q" type="search" class="input pl-9" placeholder="Cari nama, kode, atau kontak…" aria-label="Cari pemasok" />
            </div>
        </div>
        <div v-if="suppliers.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Pemasok</th>
                        <th>Kontak</th>
                        <th class="text-right">Lama kirim</th>
                        <th class="text-right">Barang</th>
                        <th class="text-right">PO berjalan</th>
                        <th v-if="canManage"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in suppliers.data" :key="s.id" :class="{ 'opacity-60': !s.is_active }">
                        <td>
                            <span class="font-medium">{{ s.name }}</span>
                            <span class="block text-xs text-slate-500">{{ s.code }}<span v-if="!s.is_active"> · nonaktif</span></span>
                            <span v-if="s.address" class="block text-xs text-slate-400">{{ s.address }}</span>
                        </td>
                        <td class="text-sm">
                            {{ s.contact_person ?? '-' }}
                            <span class="block text-xs text-slate-500">{{ [s.phone, s.email].filter(Boolean).join(' · ') }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ s.lead_time_days }} hari</td>
                        <td class="text-right tabular-nums">{{ s.products_count }}</td>
                        <td class="text-right tabular-nums">
                            <Link v-if="s.open_po_count" :href="route('purchase-orders.index', { supplier: s.id })" class="text-brand-600 hover:underline">{{
                                s.open_po_count
                            }}</Link>
                            <span v-else class="text-slate-400">0</span>
                        </td>
                        <td v-if="canManage" class="text-right">
                            <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100" :aria-label="`Ubah ${s.name}`" @click="openForm(s)">
                                <Pencil class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Pemasok tidak ditemukan" />
        <Pagination :links="suppliers.links" :from="suppliers.from" :to="suppliers.to" :total="suppliers.total" />
    </Card>

    <Modal :show="open" :title="editing ? 'Ubah pemasok' : 'Pemasok baru'" wide @close="open = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField label="Kode" for="s-code" :error="form.errors.code">
                <input id="s-code" v-model="form.code" class="input font-mono uppercase" maxlength="12" required />
            </FormField>
            <FormField label="Nama pemasok" for="s-name" :error="form.errors.name">
                <input id="s-name" v-model="form.name" class="input" required />
            </FormField>
            <FormField label="Nama kontak" for="s-contact" :error="form.errors.contact_person">
                <input id="s-contact" v-model="form.contact_person" class="input" />
            </FormField>
            <FormField label="Telepon" for="s-phone" :error="form.errors.phone">
                <input id="s-phone" v-model="form.phone" class="input" />
            </FormField>
            <FormField label="Email" for="s-email" :error="form.errors.email">
                <input id="s-email" v-model="form.email" type="email" class="input" />
            </FormField>
            <FormField label="Lama pengiriman (hari)" for="s-lead" :error="form.errors.lead_time_days">
                <input id="s-lead" v-model.number="form.lead_time_days" type="number" min="0" max="90" class="input" />
            </FormField>
            <div class="sm:col-span-2">
                <FormField label="Alamat" for="s-address" :error="form.errors.address">
                    <input id="s-address" v-model="form.address" class="input" />
                </FormField>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"
                ><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Pemasok aktif</label
            >
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>
