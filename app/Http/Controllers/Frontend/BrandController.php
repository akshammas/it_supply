<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\View\View;
use App\Models\Banner;
use App\Models\Faq;

class BrandController extends Controller
{
    /** All brands on one page, grouped A to Z, so the homepage only needs to show a few. */
    public function index(): View
    {
        $brands = Brand::where('status', true)
            ->withCount(['products' => fn ($q) => $q->where('status', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'logo', 'sort_order']);

        $groups = $brands->groupBy(function ($brand) {
            $first = mb_strtoupper(mb_substr(trim($brand->name), 0, 1));

            return preg_match('/^[A-Z]$/', $first) ? $first : '#';
        })->sortKeys();

        return view('frontend.brands.index', compact('brands', 'groups'));
    }

    public function show(Brand $brand): View
    {
        abort_unless($brand->status, 404);

        $products = $brand->products()
            ->with(['category', 'primaryImage'])
            ->where('status', true)
            ->latest()
            ->paginate(24);

        $topBanners = Banner::where('position', 'brand_top')
            ->where('status', true)
            ->whereHas('brands', fn ($b) => $b->where('brands.id', $brand->id))
            ->orderBy('sort_order')
            ->get();

        // Below-the-products content, all managed in the admin.
        $blogs = $brand->blogs()
            ->with('category')
            ->where('blogs.status', true)
            ->latest('blogs.published_at')
            ->take(3)
            ->get();

        $faqs = Faq::forBrand($brand)->get();

        return view('frontend.brands.show', compact('brand', 'products', 'topBanners', 'blogs', 'faqs'));
    }
}