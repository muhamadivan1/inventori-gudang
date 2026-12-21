<script setup lang="ts">
import { formatNumber, formatRupiah } from '@/lib/format';
import type { LineItem, ProductOption } from '@/types';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Editor baris barang yang dipakai form PO, pengeluaran, dan transfer.
 *
 * - `withCost`  : tampilkan kolom harga satuan dan subtotal (untuk PO).
 * - `available` : stok tersedia per produk di gudang terpilih (untuk pengeluaran/transfer),
 *                 dipakai untuk memberi peringatan sebelum dikirim. Pengecekan final tetap di server.
 * - `errors`    : error validasi dari Laravel, kuncinya seperti "items.0.quantity".
 */
const props = defineProps<{
    products: ProductOption[];
    withCost?: boolean;
    available?: Record<number, number> | null;
    errors?: Record<string, string | undefined>;
}>();
const items = defineModel<LineItem[]>({ required: true });

const byId = computed(() => new Map(props.products.map((p) => [p.id, p])));

function add() {
    items.value.push(props.withCost ? { product_id: null, quantity: 1, unit_cost: 0 } : { product_id: null, quantity: 1 });
}
function remove(i: number) {
    items.value.splice(i, 1);
}

/** Saat barang dipilih di PO, isi harga dengan harga pokok rata-rata sebagai titik awal. */
function onProduct(line: LineItem) {
    const p = line.product_id ? byId.value.get(line.product_id) : undefined;
    if (props.withCost && p && !line.unit_cost) line.unit_cost = Math.round(p.avg_cost);
}

const subtotal = (line: LineItem) => (line.quantity ?? 0) * (line.unit_cost ?? 0);
const total = computed(() => items.value.reduce((sum, l) => sum + subtotal(l), 0));
const availableFor = (line: LineItem) => (props.available && line.product_id ? (props.available[line.product_id] ?? 0) : null);
const tooMuch = (line: LineItem) => {
    const a = availableFor(line);
    return a !== null && (line.quantity ?? 0) > a;
};
const usedIds = computed(() => new Set(items.value.map((l) => l.product_id)));
</script>

<template>
    <div>
        <div class="overflow-x-auto rounded-lg border border-slate-200">
            <table class="table-base">
                <thead>
                    <tr>
                        <th class="w-[45%]">Barang</th>
                        <th v-if="available" class="text-right">Tersedia</th>
                        <th class="w-28 text-right">Jumlah</th>
                        <th v-if="withCost" class="w-40 text-right">Harga satuan</th>
                        <th v-if="withCost" class="text-right">Subtotal</th>
                        <th class="w-10"><span class="sr-only">Hapus</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, i) in items" :key="i">
                        <td>
                            <select
                                v-model.number="line.product_id"
                                class="input"
                                :aria-label="`Barang baris ${i + 1}`"
                                :aria-invalid="!!errors?.[`items.${i}.product_id`]"
                                @change="onProduct(line)"
                            >
                                <option :value="null" disabled>Pilih barang…</option>
                                <option v-for="p in products" :key="p.id" :value="p.id" :disabled="p.id !== line.product_id && usedIds.has(p.id)">
                                    {{ p.sku }} — {{ p.name }}
                                </option>
                            </select>
                            <p v-if="errors?.[`items.${i}.product_id`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.product_id`] }}</p>
                        </td>
                        <td v-if="available" class="text-right text-sm whitespace-nowrap tabular-nums">
                            <template v-if="line.product_id">
                                {{ formatNumber(availableFor(line)) }} <span class="text-xs text-slate-500">{{ byId.get(line.product_id)?.unit }}</span>
                            </template>
                        </td>
                        <td>
                            <input
                                v-model.number="line.quantity"
                                type="number"
                                min="1"
                                class="input text-right"
                                :class="{ 'border-amber-400': tooMuch(line) }"
                                :aria-label="`Jumlah baris ${i + 1}`"
                            />
                            <p v-if="errors?.[`items.${i}.quantity`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.quantity`] }}</p>
                            <p v-else-if="tooMuch(line)" class="mt-1 text-xs text-amber-700">Melebihi stok</p>
                        </td>
                        <td v-if="withCost">
                            <input
                                v-model.number="line.unit_cost"
                                type="number"
                                min="0"
                                step="100"
                                class="input text-right"
                                :aria-label="`Harga satuan baris ${i + 1}`"
                            />
                            <p v-if="errors?.[`items.${i}.unit_cost`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.unit_cost`] }}</p>
                        </td>
                        <td v-if="withCost" class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(subtotal(line)) }}</td>
                        <td class="text-right">
                            <button
                                type="button"
                                class="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                :aria-label="`Hapus baris ${i + 1}`"
                                @click="remove(i)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!items.length">
                        <td :colspan="withCost ? 5 : available ? 4 : 3" class="py-6 text-center text-sm text-slate-500">Belum ada barang.</td>
                    </tr>
                </tbody>
                <tfoot v-if="withCost && items.length">
                    <tr>
                        <td colspan="3" class="text-right font-medium">Total</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums">{{ formatRupiah(total) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
            <button type="button" class="btn-secondary" @click="add"><Plus class="h-4 w-4" /> Tambah barang</button>
            <p v-if="errors?.items" class="text-sm text-red-600" role="alert">{{ errors.items }}</p>
        </div>
    </div>
</template>
