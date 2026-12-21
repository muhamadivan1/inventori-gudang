<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Data gudang (lokasi penyimpanan). Hanya manajer. */
class WarehouseController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Warehouses', [
            'warehouses' => Warehouse::query()
                ->withCount(['stocks as product_count' => fn ($q) => $q->where('quantity', '>', 0)])
                ->withSum('stocks as total_quantity', 'quantity')
                ->orderBy('code')
                ->get()
                ->map(fn (Warehouse $w) => $w->only('id', 'code', 'name', 'address', 'is_active') + [
                    'product_count' => (int) $w->product_count,
                    'total_quantity' => (int) $w->total_quantity,
                    'value' => round((float) DB::table('stocks')->join('products', 'products.id', '=', 'stocks.product_id')
                        ->where('stocks.warehouse_id', $w->id)->sum(DB::raw('stocks.quantity * products.avg_cost')), 2),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Warehouse::create($this->validated($request));

        return back()->with('success', 'Gudang ditambahkan.');
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $this->validated($request, $warehouse);
        // Gudang yang masih berisi barang tidak boleh dinonaktifkan agar stok tidak "hilang" dari form
        if (! ($data['is_active'] ?? true) && $warehouse->stocks()->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'Pindahkan atau keluarkan semua barang sebelum menonaktifkan gudang.']);
        }
        $warehouse->update($data);

        return back()->with('success', 'Data gudang diperbarui.');
    }

    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'code' => ['required', 'string', 'max:10', 'alpha_dash', Rule::unique('warehouses', 'code')->ignore($warehouse)],
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], [], ['code' => 'kode', 'name' => 'nama gudang', 'address' => 'alamat']);
    }
}
