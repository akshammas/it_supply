<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBrandRequest;
use App\Http\Requests\Admin\UpdateBrandRequest;
use App\Models\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BrandController extends Controller
{
    private const PER_PAGE_OPTIONS = [25, 50, 100];

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        // Sort by: '' = the saved display order (ties: oldest added first, as before), newest / oldest = date added, name_asc = A to Z, name_desc = Z to A
        $sort = in_array($request->input('sort'), ['newest', 'oldest', 'name_asc', 'name_desc'], true) ? $request->input('sort') : '';

        $query = Brand::withCount('products')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->when($sort === 'newest', fn ($q) => $q->orderByDesc('id'))
            ->when($sort === 'oldest', fn ($q) => $q->orderBy('id'))
            ->when($sort === 'name_asc', fn ($q) => $q->orderBy('name'))
            ->when($sort === 'name_desc', fn ($q) => $q->orderByDesc('name'))
            ->when($sort === '', fn ($q) => $q->orderBy('sort_order')->orderBy('id'));

        // Rows per page: 25, 50 or 100. The choice is remembered while the admin stays logged in.
        if (in_array($request->integer('per_page'), self::PER_PAGE_OPTIONS, true)) {
            $request->session()->put('admin_brands_per_page', $request->integer('per_page'));
        }
        $perPage = $request->session()->get('admin_brands_per_page', self::PER_PAGE_OPTIONS[0]);

        $brands = $query->paginate($perPage)->withQueryString();

        // e.g. switching from 25 to 100 while on page 4 would otherwise show an empty page
        if ($brands->isEmpty() && $brands->currentPage() > 1) {
            $brands = $query->paginate($perPage, ['*'], 'page', $brands->lastPage())->withQueryString();
        }

        return view('admin.brands.index', [
            'brands' => $brands,
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
        ]);
    }

    public function create(): View
    {
        return view('admin.brands.form', ['brand' => new Brand()]);
    }

    public function store(StoreBrandRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = $data['slug'] ?: Str::slug($data['name']);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('brands', 'public');
        }

        Brand::create($data);

        return redirect()->route('admin.brands.index')->with('status', 'Brand created.');
    }

    public function edit(Brand $brand): View
    {
        return view('admin.brands.form', compact('brand'));
    }

    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = $data['slug'] ?: Str::slug($data['name']);

        if ($request->hasFile('logo')) {
            if ($brand->logo) {
                Storage::disk('public')->delete($brand->logo);
            }
            $data['logo'] = $request->file('logo')->store('brands', 'public');
        }

        $brand->update($data);

        return redirect()->route('admin.brands.index')->with('status', 'Brand updated.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->products()->exists()) {
            return back()->withErrors('Cannot delete a brand that still has products assigned.');
        }

        if ($brand->logo) {
            Storage::disk('public')->delete($brand->logo);
        }

        $brand->delete();

        return redirect()->route('admin.brands.index')->with('status', 'Brand deleted.');
    }

    /**
     * Bulk actions from the brand list checkboxes.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:activate,deactivate,delete'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['exists:brands,id'],
        ], [
            'ids.required' => 'Select at least one brand first.',
        ]);

        // Each brand is saved or deleted one by one, so every change is written to the activity log
        $brands = Brand::whereIn('id', $data['ids'])->get();

        if ($data['action'] !== 'delete') {
            $status = $data['action'] === 'activate';
            $brands->each(fn (Brand $brand) => $brand->update(['status' => $status]));

            return back()->with('status', $brands->count().' brand(s) '.($status ? 'activated.' : 'deactivated.'));
        }

        // Same rule as the single Delete button: a brand that still has products is kept
        $brands->loadCount('products');
        [$inUse, $unused] = $brands->partition(fn (Brand $brand) => $brand->products_count > 0);

        foreach ($unused as $brand) {
            if ($brand->logo) {
                Storage::disk('public')->delete($brand->logo);
            }
            $brand->delete();
        }

        $response = back();

        if ($unused->isNotEmpty()) {
            $response->with('status', $unused->count().' brand(s) deleted.');
        }

        if ($inUse->isNotEmpty()) {
            $response->withErrors('Not deleted because products are still assigned: '.$inUse->pluck('name')->implode(', ').'.');
        }

        return $response;
    }
}