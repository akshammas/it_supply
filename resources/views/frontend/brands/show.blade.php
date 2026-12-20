@extends('frontend.layouts.app')
@php
    $seoCompany = \App\Models\Setting::get('company_name') ?: config('app.name');
    $seoText    = trim(preg_replace('/\s+/', ' ', strip_tags((string) $brand->description)));
@endphp
@section('title', $brand->meta_title ?: $brand->name . ' Products in Dubai, UAE | ' . $seoCompany)
@section('meta_description', $brand->meta_description ?: \Illuminate\Support\Str::limit(
    'Buy ' . $brand->name . ' products in Dubai, UAE. ' . ($seoText !== '' ? $seoText . ' ' : '') . 'Genuine products, UAE delivery. Request a quote from ' . $seoCompany . '.', 158))

@section('content')
<div class="container py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('brands.index') }}">Brands</a></li>
            <li class="breadcrumb-item active">{{ $brand->name }}</li>
        </ol>
    </nav>
    @include('frontend.partials.breadcrumb-schema', ['crumbs' => [['Home', route('home')], ['Brands', route('brands.index')], [$brand->name, route('brands.show', $brand)]]])
    @include('frontend.partials.top-banners', ['banners' => $topBanners, 'carouselId' => 'brandTopCarousel'])
    <div class="d-flex align-items-center gap-3 mb-3">
        @if($brand->logo)
            <img src="{{ Storage::url($brand->logo) }}" style="max-height:60px;" alt="{{ $brand->name }}">
        @endif
        <h1 class="h2 mb-0">{{ $brand->name }}</h1>
    </div>
    @if($brand->description)
        <p class="text-muted">{{ $brand->description }}</p>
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
            'name' => $brand->name,
            'seoContent' => $brand->seo_content,
            'blogs' => $blogs,
            'faqs' => $faqs,
        ])
    @endif
</div>

@include('frontend.partials.quote-cta')
@endsection