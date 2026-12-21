<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin() || $this->user()->isPurchasing();
    }

    /** SKU disimpan huruf besar tanpa spasi di awal/akhir agar pencarian konsisten. */
    protected function prepareForValidation(): void
    {
        $this->merge(['sku' => strtoupper(trim((string) $this->input('sku')))]);
    }

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category_id' => ['required', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'unit' => ['required', Rule::in(config('inventory.units'))],
            'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reorder_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama barang', 'category_id' => 'kategori', 'supplier_id' => 'pemasok', 'unit' => 'satuan',
            'min_stock' => 'stok minimum', 'reorder_qty' => 'jumlah pesan ulang', 'description' => 'keterangan',
        ];
    }

    public function messages(): array
    {
        return ['sku.regex' => 'SKU hanya boleh berisi huruf, angka, dan tanda minus.'];
    }
}
