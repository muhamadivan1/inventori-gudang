<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDateTime } from '@/lib/format';
import type { NamedOption, OpnameStatus, Paginated, WarehouseOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

interface OpnameRow {
    id: number;
    number: string;
    warehouse: string;
    status: OpnameStatus;
    status_label: string;
    items_count: number;
    counted_count: number;
    creator: string;
    poster: string | null;
    created_at: string;
    posted_at: string | null;
}

const props = defineProps<{ opnames: Paginated<OpnameRow>; warehouses: WarehouseOption[]; categories: NamedOption[]; canCreate: boolean }>();

const open = ref(false);
const form = useForm({ warehouse_id: props.warehouses[0]?.id ?? null, category_id: null as number | null, notes: '' });
const start = () => form.post(route('opnames.store'));
</script>

<template>
    <Head title="Stock Opname" />
    <PageHeader title="Stock Opname" subtitle="Hitung fisik barang di gudang. Staf gudang menghitung, manajer memposting selisihnya.">
        <button v-if="canCreate" type="button" class="btn-primary" @click="open = true"><Plus class="h-4 w-4" /> Mulai opname</button>
    </PageHeader>

    <Card flush>
        <div v-if="opnames.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Gudang</th>
                        <th>Status</th>
                        <th>Progres hitung</th>
                        <th>Dimulai</th>
                        <th>Diposting</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="o in opnames.data" :key="o.id">
                        <td>
                            <Link :href="route('opnames.show', o.id)" class="font-mono text-sm font-medium hover:text-brand-600">{{ o.number }}</Link>
                            <span class="block text-xs text-slate-500">{{ o.creator }}</span>
                        </td>
                        <td>{{ o.warehouse }}</td>
                        <td><StatusBadge :status="o.status" :label="o.status_label" /></td>
                        <td class="min-w-36">
                            <div class="flex items-center gap-2 text-xs text-slate-500">
                                <div class="h-1.5 flex-1 rounded-full bg-slate-100">
                                    <div
                                        class="h-1.5 rounded-full bg-brand-500"
                                        :style="{ width: `${(o.counted_count / Math.max(o.items_count, 1)) * 100}%` }"
                                    />
                                </div>
                                {{ o.counted_count }}/{{ o.items_count }}
                            </div>
                        </td>
                        <td class="text-sm whitespace-nowrap">{{ formatDateTime(o.created_at) }}</td>
                        <td class="text-sm whitespace-nowrap">
                            {{ formatDateTime(o.posted_at) }}<span v-if="o.poster" class="block text-xs text-slate-500">{{ o.poster }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Belum ada stock opname" text="Lakukan opname rutin agar stok di sistem sesuai dengan fisik." />
        <Pagination :links="opnames.links" :from="opnames.from" :to="opnames.to" :total="opnames.total" />
    </Card>

    <Modal :show="open" title="Mulai stock opname" @close="open = false">
        <form class="space-y-4" @submit.prevent="start">
            <FormField label="Gudang" for="o-warehouse" :error="form.errors.warehouse_id">
                <select id="o-warehouse" v-model="form.warehouse_id" class="input" required>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
            </FormField>
            <FormField label="Kategori" for="o-category" :error="form.errors.category_id" hint="Kosongkan untuk menghitung semua barang aktif.">
                <select id="o-category" v-model="form.category_id" class="input">
                    <option :value="null">Semua kategori</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </FormField>
            <FormField label="Catatan" for="o-notes" :error="form.errors.notes">
                <input id="o-notes" v-model="form.notes" class="input" maxlength="500" />
            </FormField>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Buat lembar hitung</button>
            </div>
        </form>
    </Modal>
</template>
