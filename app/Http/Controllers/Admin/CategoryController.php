<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Kategori barang. Hanya manajer. */
class CategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Categories', [
            'categories' => Category::query()->withCount('products')->orderBy('name')->get()
                ->map(fn (Category $c) => $c->only('id', 'name') + ['products_count' => (int) $c->products_count]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Category::create($request->validate(['name' => ['required', 'string', 'min:2', 'max:80', 'unique:categories,name']], [], ['name' => 'nama kategori']));

        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $category->update($request->validate(['name' => ['required', 'string', 'min:2', 'max:80', Rule::unique('categories', 'name')->ignore($category)]], [], ['name' => 'nama kategori']));

        return back()->with('success', 'Kategori diperbarui.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'Kategori yang masih dipakai barang tidak bisa dihapus.');
        }
        $category->delete();

        return back()->with('success', 'Kategori dihapus.');
    }
}
