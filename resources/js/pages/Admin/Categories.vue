<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

defineProps<{ categories: { id: number; name: string; products_count: number }[] }>();

const createForm = useForm({ name: '' });
const create = () => createForm.post(route('admin.categories.store'), { preserveScroll: true, onSuccess: () => createForm.reset() });

// Ubah nama langsung di baris (inline edit)
const editingId = ref<number | null>(null);
const editForm = useForm({ name: '' });
function startEdit(c: { id: number; name: string }) {
    editingId.value = c.id;
    editForm.clearErrors();
    editForm.name = c.name;
}
const saveEdit = () => editForm.put(route('admin.categories.update', editingId.value!), { preserveScroll: true, onSuccess: () => (editingId.value = null) });
const remove = (c: { id: number; name: string }) => {
    if (window.confirm(`Hapus kategori ${c.name}?`)) router.delete(route('admin.categories.destroy', c.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Kategori" />
    <PageHeader title="Kategori barang" subtitle="Dipakai untuk mengelompokkan barang, laporan nilai persediaan, dan opname per kategori." />

    <Card class="max-w-2xl" flush>
        <form class="flex gap-2 border-b border-slate-100 p-4" @submit.prevent="create">
            <input v-model="createForm.name" class="input" placeholder="Nama kategori baru" aria-label="Nama kategori baru" maxlength="80" />
            <button type="submit" class="btn-primary shrink-0" :disabled="createForm.processing"><Plus class="h-4 w-4" /> Tambah</button>
        </form>
        <p v-if="createForm.errors.name" class="px-4 pt-2 text-sm text-red-600">{{ createForm.errors.name }}</p>
        <ul class="divide-y divide-slate-100">
            <li v-for="c in categories" :key="c.id" class="flex items-center gap-3 px-4 py-3">
                <template v-if="editingId === c.id">
                    <input v-model="editForm.name" class="input" :aria-label="`Nama baru ${c.name}`" @keyup.enter="saveEdit" />
                    <button type="button" class="rounded p-1.5 text-emerald-600 hover:bg-emerald-50" aria-label="Simpan" @click="saveEdit">
                        <Check class="h-4 w-4" />
                    </button>
                    <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Batal" @click="editingId = null">
                        <X class="h-4 w-4" />
                    </button>
                </template>
                <template v-else>
                    <span class="flex-1">{{ c.name }}</span>
                    <span class="text-xs text-slate-500">{{ c.products_count }} barang</span>
                    <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100" :aria-label="`Ubah ${c.name}`" @click="startEdit(c)">
                        <Pencil class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600 disabled:opacity-30"
                        :disabled="c.products_count > 0"
                        :title="c.products_count ? 'Masih dipakai barang' : undefined"
                        :aria-label="`Hapus ${c.name}`"
                        @click="remove(c)"
                    >
                        <Trash2 class="h-4 w-4" />
                    </button>
                </template>
            </li>
        </ul>
        <p v-if="editForm.errors.name" class="px-4 pb-3 text-sm text-red-600">{{ editForm.errors.name }}</p>
    </Card>
</template>
