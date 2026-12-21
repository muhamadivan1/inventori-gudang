<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Data pemasok. Tambah/ubah lewat modal di halaman daftar. */
class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->toString();

        return Inertia::render('Suppliers/Index', [
            'suppliers' => Supplier::query()
                ->search($q)
                ->withCount(['products', 'purchaseOrders as open_po_count' => fn ($p) => $p->whereIn('status', PurchaseOrderStatus::openValues())])
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (Supplier $s) => $s->only('id', 'code', 'name', 'contact_person', 'phone', 'email', 'address', 'lead_time_days', 'is_active', 'products_count', 'open_po_count')),
            'filters' => ['q' => $q],
            'canManage' => $request->user()->can('manage-master-data'),
        ]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validated());

        return back()->with('success', "Pemasok {$supplier->name} ditambahkan.");
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return back()->with('success', 'Data pemasok diperbarui.');
    }
}
