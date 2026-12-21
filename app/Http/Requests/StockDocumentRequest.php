<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi bersama untuk pengeluaran barang dan transfer antargudang.
 * Kecukupan stok dicek di StockService (di dalam transaksi + kunci baris).
 */
class StockDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isWarehouse() || $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $activeWarehouse = Rule::exists('warehouses', 'id')->where('is_active', true);
        $rules = [
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventory.max_document_lines')],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];

        if ($this->routeIs('transfers.*')) {
            return $rules + [
                'from_warehouse_id' => ['required', $activeWarehouse],
                'to_warehouse_id' => ['required', 'different:from_warehouse_id', $activeWarehouse],
                'notes' => ['nullable', 'string', 'max:500'],
            ];
        }

        return $rules + [
            'warehouse_id' => ['required', $activeWarehouse],
            'recipient' => ['required', 'string', 'min:2', 'max:100'],
            'purpose' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang', 'from_warehouse_id' => 'gudang asal', 'to_warehouse_id' => 'gudang tujuan',
            'recipient' => 'penerima', 'purpose' => 'keperluan', 'items' => 'daftar barang',
            'items.*.product_id' => 'barang', 'items.*.quantity' => 'jumlah',
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.product_id.distinct' => 'Barang yang sama tercantum lebih dari sekali.',
            'to_warehouse_id.different' => 'Gudang tujuan harus berbeda dengan gudang asal.',
        ];
    }
}
