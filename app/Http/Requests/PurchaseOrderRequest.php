<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // izin dicek oleh PurchaseOrderPolicy di controller
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventory.max_document_lines')],
            'items.*.product_id' => ['required', 'distinct', Rule::exists('products', 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:1000000000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'supplier_id' => 'pemasok', 'warehouse_id' => 'gudang tujuan', 'order_date' => 'tanggal PO',
            'expected_date' => 'perkiraan tiba', 'items' => 'daftar barang',
            'items.*.product_id' => 'barang', 'items.*.quantity' => 'jumlah', 'items.*.unit_cost' => 'harga satuan',
        ];
    }

    public function messages(): array
    {
        return ['items.*.product_id.distinct' => 'Barang yang sama tercantum lebih dari sekali.'];
    }
}
