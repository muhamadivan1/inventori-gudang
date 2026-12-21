<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatDateTime, formatNumber, formatRupiah } from '@/lib/format';
import type { PoStatus } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Check, PackageCheck, Pencil, Printer, Send, Undo2, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

interface Item {
    id: number;
    product: { id: number; sku: string; name: string; unit: string };
    quantity: number;
    received_quantity: number;
    remaining: number;
    unit_cost: number;
    subtotal: number;
}

const props = defineProps<{
    order: {
        id: number;
        number: string;
        status: PoStatus;
        status_label: string;
        creator: string;
        order_date: string;
        expected_date: string | null;
        is_overdue: boolean;
        total: number;
        notes: string | null;
        supplier: { id: number; code: string; name: string; contact_person: string | null; phone: string | null; email: string | null; address: string | null };
        warehouse: { id: number; code: string; name: string };
        approver: string | null;
        approved_at: string | null;
        submitted_at: string | null;
        items: Item[];
        receipts: {
            id: number;
            number: string;
            delivery_note: string | null;
            notes: string | null;
            received_at: string;
            user: string;
            items: { product: string; unit: string; quantity: number }[];
        }[];
    };
    can: { update: boolean; submit: boolean; approve: boolean; reject: boolean; cancel: boolean; receive: boolean };
    ownOrderPendingApproval: boolean;
}>();

const busy = ref(false);
const post = (name: string, confirmText?: string) => {
    if (confirmText && !window.confirm(confirmText)) return;
    router.post(route(name, props.order.id), {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
};

// Kembalikan ke pembuat dengan alasan
const rejectOpen = ref(false);
const rejectForm = useForm({ reason: '' });
const reject = () =>
    rejectForm.post(route('purchase-orders.reject', props.order.id), {
        preserveScroll: true,
        onSuccess: () => ((rejectOpen.value = false), rejectForm.reset()),
    });

// Penerimaan barang: default terisi sisa pesanan, staf gudang mengoreksi sesuai fisik yang datang
const receiveOpen = ref(false);
const receiveForm = useForm({ quantities: {} as Record<number, number | null>, delivery_note: '', notes: '' });
function openReceive() {
    receiveForm.clearErrors();
    receiveForm.quantities = Object.fromEntries(props.order.items.filter((i) => i.remaining > 0).map((i) => [i.id, i.remaining]));
    receiveOpen.value = true;
}
// Error stok dikirim server dengan kunci "items"
const receiveErrors = computed(() => receiveForm.errors as Record<string, string | undefined>);
const receive = () =>
    receiveForm.post(route('purchase-orders.receive', props.order.id), { preserveScroll: true, onSuccess: () => (receiveOpen.value = false) });

const progress = computed(() => {
    const ordered = props.order.items.reduce((s, i) => s + i.quantity, 0);
    const received = props.order.items.reduce((s, i) => s + i.received_quantity, 0);
    return ordered ? Math.round((received / ordered) * 100) : 0;
});
// Cetak PO untuk dikirim ke pemasok (tampilan cetak memakai CSS print bawaan browser)
const printPage = () => window.print();
const showProgress = computed(() => ['approved', 'partially_received', 'received'].includes(props.order.status));
</script>

<template>
    <Head :title="order.number" />
    <PageHeader :title="order.number" :subtitle="`${order.supplier.name} → ${order.warehouse.name}`">
        <template #before>
            <Link :href="route('purchase-orders.index')" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink"
                ><ArrowLeft class="h-4 w-4" /> Purchase Order</Link
            >
        </template>
        <Link v-if="can.update" :href="route('purchase-orders.edit', order.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
        <button v-if="can.submit" type="button" class="btn-primary" :disabled="busy" @click="post('purchase-orders.submit')">
            <Send class="h-4 w-4" /> Ajukan
        </button>
        <button v-if="can.reject" type="button" class="btn-secondary" @click="rejectOpen = true"><Undo2 class="h-4 w-4" /> Kembalikan</button>
        <button v-if="can.approve" type="button" class="btn-primary" :disabled="busy" @click="post('purchase-orders.approve')">
            <Check class="h-4 w-4" /> Setujui
        </button>
        <button v-if="can.receive" type="button" class="btn-primary" @click="openReceive"><PackageCheck class="h-4 w-4" /> Terima barang</button>
        <button
            v-if="can.cancel"
            type="button"
            class="btn-secondary text-red-600"
            :disabled="busy"
            @click="post('purchase-orders.cancel', `Batalkan ${order.number}? Tindakan ini tidak bisa dibatalkan.`)"
        >
            <X class="h-4 w-4" /> Batalkan
        </button>
        <button type="button" class="btn-secondary" aria-label="Cetak" @click="printPage"><Printer class="h-4 w-4" /></button>
    </PageHeader>

    <div v-if="ownOrderPendingApproval" class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
        PO ini Anda buat sendiri, jadi harus disetujui oleh manajer lain (pemisahan tugas).
    </div>
    <div v-if="order.is_overdue" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        Barang terlambat datang. Perkiraan tiba {{ formatDate(order.expected_date) }}. Hubungi {{ order.supplier.contact_person ?? 'pemasok' }}
        <span v-if="order.supplier.phone">di {{ order.supplier.phone }}</span
        >.
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <Card flush>
                <template #action>
                    <StatusBadge :status="order.status" :label="order.status_label" />
                </template>
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="text-right">Dipesan</th>
                                <th class="text-right">Diterima</th>
                                <th class="text-right">Harga satuan</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="i in order.items" :key="i.id">
                                <td>
                                    <Link :href="route('products.show', i.product.id)" class="font-medium hover:text-brand-600">{{ i.product.name }}</Link>
                                    <span class="block text-xs text-slate-500">{{ i.product.sku }}</span>
                                </td>
                                <td class="text-right whitespace-nowrap tabular-nums">{{ formatNumber(i.quantity) }} {{ i.product.unit }}</td>
                                <td
                                    class="text-right tabular-nums"
                                    :class="i.remaining === 0 ? 'text-emerald-600' : i.received_quantity ? 'text-violet-600' : 'text-slate-400'"
                                >
                                    {{ formatNumber(i.received_quantity) }}
                                </td>
                                <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.unit_cost) }}</td>
                                <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.subtotal) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="text-right font-medium">Total</td>
                                <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ formatRupiah(order.total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div v-if="showProgress" class="border-t border-slate-100 px-5 py-3">
                    <div class="flex justify-between text-xs text-slate-500">
                        <span>Barang diterima</span><span>{{ progress }}%</span>
                    </div>
                    <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-emerald-500" :style="{ width: `${progress}%` }" /></div>
                </div>
            </Card>

            <Card title="Riwayat penerimaan barang" flush>
                <ul v-if="order.receipts.length" class="divide-y divide-slate-100">
                    <li v-for="r in order.receipts" :key="r.id" class="px-5 py-3">
                        <div class="flex flex-wrap justify-between gap-2">
                            <span class="font-mono text-sm font-medium">{{ r.number }}</span>
                            <span class="text-xs text-slate-500">{{ formatDateTime(r.received_at) }} · {{ r.user }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">{{ r.items.map((x) => `${x.product} ${x.quantity} ${x.unit}`).join(', ') }}</p>
                        <p v-if="r.delivery_note || r.notes" class="mt-0.5 text-xs text-slate-500">
                            <span v-if="r.delivery_note">Surat jalan {{ r.delivery_note }}</span
                            ><span v-if="r.delivery_note && r.notes"> · </span>{{ r.notes }}
                        </p>
                    </li>
                </ul>
                <p v-else class="px-5 py-6 text-center text-sm text-slate-500">Belum ada barang yang diterima.</p>
            </Card>
        </div>

        <div class="space-y-6">
            <Card title="Detail">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Tanggal PO</dt>
                        <dd>{{ formatDate(order.order_date) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Perkiraan tiba</dt>
                        <dd :class="{ 'font-medium text-red-600': order.is_overdue }">{{ formatDate(order.expected_date) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Gudang tujuan</dt>
                        <dd class="text-right">{{ order.warehouse.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Dibuat oleh</dt>
                        <dd>{{ order.creator }}</dd>
                    </div>
                    <div v-if="order.submitted_at" class="flex justify-between gap-3">
                        <dt class="text-slate-500">Diajukan</dt>
                        <dd>{{ formatDateTime(order.submitted_at) }}</dd>
                    </div>
                    <div v-if="order.approver" class="flex justify-between gap-3">
                        <dt class="text-slate-500">Disetujui</dt>
                        <dd class="text-right">
                            {{ order.approver }}<span class="block text-xs text-slate-500">{{ formatDateTime(order.approved_at) }}</span>
                        </dd>
                    </div>
                </dl>
                <p v-if="order.notes" class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">{{ order.notes }}</p>
            </Card>
            <Card title="Pemasok">
                <p class="font-medium">{{ order.supplier.name }}</p>
                <p class="text-xs text-slate-500">{{ order.supplier.code }}</p>
                <p class="mt-2 text-sm">{{ order.supplier.contact_person }}</p>
                <p class="text-sm text-slate-600">{{ [order.supplier.phone, order.supplier.email].filter(Boolean).join(' · ') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ order.supplier.address }}</p>
            </Card>
        </div>
    </div>

    <Modal :show="rejectOpen" title="Kembalikan PO ke pembuat" @close="rejectOpen = false">
        <form class="space-y-4" @submit.prevent="reject">
            <FormField label="Alasan" for="reason" :error="rejectForm.errors.reason" hint="Pembuat PO akan menerima alasan ini sebagai notifikasi.">
                <textarea id="reason" v-model="rejectForm.reason" rows="3" class="input" required />
            </FormField>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="rejectOpen = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="rejectForm.processing">Kembalikan</button>
            </div>
        </form>
    </Modal>

    <Modal :show="receiveOpen" title="Terima barang" wide @close="receiveOpen = false">
        <form class="space-y-4" @submit.prevent="receive">
            <p class="text-sm text-slate-600">Isi jumlah yang benar-benar datang hari ini ke {{ order.warehouse.name }}. Barang yang belum datang biarkan 0.</p>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="text-right">Sisa pesanan</th>
                            <th class="w-32 text-right">Diterima</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="i in order.items.filter((x) => x.remaining > 0)" :key="i.id">
                            <td>{{ i.product.name }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatNumber(i.remaining) }} {{ i.product.unit }}</td>
                            <td>
                                <input
                                    v-model.number="receiveForm.quantities[i.id]"
                                    type="number"
                                    min="0"
                                    :max="i.remaining"
                                    class="input text-right"
                                    :aria-label="`Jumlah diterima ${i.product.name}`"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="receiveErrors.items" class="text-sm text-red-600" role="alert">{{ receiveErrors.items }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="No. surat jalan pemasok" for="dn" :error="receiveForm.errors.delivery_note">
                    <input id="dn" v-model="receiveForm.delivery_note" class="input" maxlength="50" />
                </FormField>
                <FormField label="Catatan" for="rnotes" :error="receiveForm.errors.notes">
                    <input id="rnotes" v-model="receiveForm.notes" class="input" maxlength="500" placeholder="Mis. 2 dus penyok" />
                </FormField>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="receiveOpen = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="receiveForm.processing">Simpan penerimaan</button>
            </div>
        </form>
    </Modal>
</template>
