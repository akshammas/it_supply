@extends('frontend.layouts.app')
@php
    $seoCompany = \App\Models\Setting::get('company_name') ?: config('app.name');
    $seoText    = trim(preg_replace('/\s+/', ' ', strip_tags((string) $category->description)));
@endphp
@section('title', $category->meta_title ?: 'Buy ' . $category->name . ' in Dubai, UAE | ' . $seoCompany)
@section('meta_description', $category->meta_description ?: \Illuminate\Support\Str::limit(
    $category->name . ' supplier in Dubai, UAE. ' . ($seoText !== '' ? $seoText . ' ' : '') . 'Genuine products, UAE delivery. Request a quote from ' . $seoCompany . '.', 158))

@section('content')
<div class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Categories</a></li>
            <li class="breadcrumb-item active">{{ $category->name }}</li>
        </ol>
    </nav>
    @include('frontend.partials.breadcrumb-schema', ['crumbs' => [['Home', route('home')], ['Categories', route('products.index')], [$category->name, route('categories.show', $category)]]])

    <h1 class="h2">{{ $category->name }}</h1>
        {{-- CATEGORY TOP BANNER(S) --}}
    @if($topBanners->isNotEmpty())
        @php
            // Use the first banner's real size for all slides so the height never jumps
            $file = Storage::disk('public')->path($topBanners->first()->image);
            $size = is_file($file) ? @getimagesize($file) : false;
            $w = $size[0] ?? 1240;
            $h = $size[1] ?? 300;
        @endphp
        <div id="categoryTopCarousel" class="carousel slide carousel-fade rounded-4 overflow-hidden mb-4"
             data-bs-ride="carousel" data-bs-interval="5000">
            @if($topBanners->count() > 1)
                <div class="carousel-indicators">
                    @foreach($topBanners as $banner)
                        <button type="button" data-bs-target="#categoryTopCarousel" data-bs-slide-to="{{ $loop->index }}"
                                class="{{ $loop->first ? 'active' : '' }}" aria-label="Slide {{ $loop->iteration }}"></button>
                    @endforeach
                </div>
            @endif
            <div class="carousel-inner">
                @foreach($topBanners as $banner)
                    @php $tag = $banner->link_url ? 'a' : 'div'; @endphp
                    <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                        <{{ $tag }} @if($banner->link_url) href="{{ $banner->link_url }}" @endif
                                    class="d-block position-relative text-decoration-none">
                            <img src="{{ Storage::url($banner->image) }}"
                                 alt="{{ $banner->title ?? $category->name }}"
                                 class="img-fluid w-100 d-block"
                                 width="{{ $w }}" height="{{ $h }}"
                                 decoding="async"
                                 @if(!$loop->first) loading="lazy" @endif
                                 style="aspect-ratio: {{ $w }} / {{ $h }}; object-fit: cover;">
                            @if($banner->title)
                                <div class="position-absolute bottom-0 start-0 w-100 p-3 p-md-4 text-white d-none d-md-block"
                                     style="background:linear-gradient(transparent, rgba(0,0,0,.65));">
                                    <div class="fw-bold fs-5">{{ $banner->title }}</div>
                                    @if($banner->subtitle)<div class="small text-white-50">{{ $banner->subtitle }}</div>@endif
                                </div>
                            @endif
                        </{{ $tag }}>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    @if($category->description)
        <p class="text-muted">{{ $category->description }}</p>
    @endif

    @if($children->isNotEmpty())
        <style>
            .subcat-card { display: flex; flex-direction: column; align-items: center; height: 100%; padding: .5rem .5rem .85rem; background: #fff; border: 1px solid #e3e6ec; border-radius: 1rem; text-decoration: none !important; text-align: center; transition: .15s; }
            .subcat-card:hover { border-color: var(--brand-red); box-shadow: 0 .6rem 1.4rem rgba(16, 24, 40, .12); transform: translateY(-3px); }
            .subcat-media { width: 100%; aspect-ratio: 2 / 1; border-radius: .75rem; background: var(--brand-red-light); display: flex; align-items: center; justify-content: center; overflow: hidden; margin-bottom: .65rem; }
            .subcat-media img { width: 100%; height: 100%; object-fit: contain; padding: 2px; transition: transform .2s; }
            .subcat-card:hover .subcat-media img { transform: scale(1.05); }
            .subcat-media i { font-size: 2.4rem; color: var(--brand-text, var(--brand-red)); }
            .subcat-card .subcat-name { font-weight: 600; font-size: .95rem; line-height: 1.3; color: var(--ink); }
        </style>
        <section class="mb-4" aria-label="Sub-categories of {{ $category->name }}">
            <div class="section-eyebrow">Browse</div>
            <h3 class="h5 fw-bold mb-3">Sub-categories</h3>
            <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
                @foreach($children as $child)
                    <div class="col">
                        <a href="{{ route('categories.show', $child) }}" class="subcat-card">
                            <span class="subcat-media">
                                @if($child->image)
                                    <img src="{{ Storage::url($child->image) }}" alt="{{ $child->name }}" loading="lazy">
                                @else
                                    <i class="bi {{ $child->icon ?: 'bi-box2' }}"></i>
                                @endif
                            </span>
                            <span class="subcat-name">{{ $child->name }}</span>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($products->count())
        <div class="row">
            @foreach($products as $product)
                @include('frontend.partials.product-card', ['product' => $product])
            @endforeach
        </div>
        <div class="mt-3">{{ $products->links() }}</div>
    @else
        <p class="text-muted py-5 text-center">Connect With Us for Product Pricing & Availability.</p>
    @endif

    @if($products->currentPage() === 1)
        @include('frontend.partials.listing-extras', [
            'name' => $category->name,
            'seoContent' => $category->seo_content,
            'blogs' => $blogs,
            'faqs' => $faqs,
        ])
    @endif
</div>

@include('frontend.partials.quote-cta')
@endsection