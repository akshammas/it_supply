@extends('frontend.layouts.app')
@php $seoCompany = \App\Models\Setting::get('company_name') ?: config('app.name'); @endphp
@if(request()->filled('q') || request()->routeIs('search'))
    {{-- search result pages should not be indexed --}}
    @section('robots', 'noindex, follow')
@endif
@section('title', (($heading ?? 'All Products') === 'All Products' ? 'IT Products in Dubai, UAE' : $heading . ' in Dubai, UAE').' | '.$seoCompany)
@section('meta_description', 'Servers, laptops, networking and storage from trusted brands. Genuine IT products in Dubai with UAE delivery. Request a quote from '.$seoCompany.'.')

@section('content')
<div class="container py-4">
    <h1 class="h3 mb-4">{{ $heading ?? 'All Products' }}</h1>

    <div class="row">
        <div class="col-lg-3 mb-4">
            <form method="GET" class="card shadow-sm">
                <div class="card-body">
                    <input type="hidden" name="q" value="{{ request('q') }}">

                    <label class="form-label small text-uppercase text-muted">Brand</label>
                    <select name="brand" class="form-select mb-3" onchange="this.form.submit()">
                        <option value="">All Brands</option>
                        @foreach($brands as $brand)
                            <option value="{{ $brand->slug }}" @selected(request('brand') === $brand->slug)>{{ $brand->name }}</option>
                        @endforeach
                    </select>

                    <label class="form-label small text-uppercase text-muted">Category</label>
                    <select name="category" class="form-select mb-3" onchange="this.form.submit()">
                        <option value="">All Categories</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>{{ $category->name }}</option>
                        @endforeach
                    </select>

                    <label class="form-label small text-uppercase text-muted">Availability</label>
                    <select name="stock_status" class="form-select mb-3" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="in_stock" @selected(request('stock_status')==='in_stock')>In Stock</option>
                        <option value="preorder" @selected(request('stock_status')==='preorder')>Pre-order</option>
                    </select>


                    <a href="{{ url()->current() }}" class="btn btn-sm btn-outline-secondary w-100">Clear Filters</a>
                </div>
            </form>
        </div>

        <div class="col-lg-9">
            <div class="d-flex justify-content-end mb-3">
                <form method="GET" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="q" value="{{ request('q') }}">
                    <input type="hidden" name="brand" value="{{ request('brand') }}">
                    <input type="hidden" name="category" value="{{ request('category') }}">
                    <label class="small text-muted mb-0">Sort:</label>
                    <select name="sort" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                        <option value="">Newest</option>
                        <option value="price_asc" @selected(request('sort')==='price_asc')>Price: Low to High</option>
                        <option value="price_desc" @selected(request('sort')==='price_desc')>Price: High to Low</option>
                        <option value="name" @selected(request('sort')==='name')>Name</option>
                    </select>
                </form>
            </div>

            @if($products && $products->count())
                <div class="row">
                    @foreach($products as $product)
                        @include('frontend.partials.product-card', ['product' => $product])
                    @endforeach
                </div>
                <div class="mt-3">{{ $products->links() }}</div>
            @else
                <div class="text-center text-muted py-5">
                    <i class="bi bi-search fs-1"></i>
                    <p class="mt-3">No products found. Try adjusting your filters{{ request('q') ? ' or search term' : '' }}.</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection