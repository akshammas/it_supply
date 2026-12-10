@php
    $seoCompany = \App\Models\Setting::get('company_name') ?: config('app.name');
    $total      = $brands->count();
    // Brands you gave a priority (Sort order 1, 2, 3 ...) come first; the rest follow A to Z.
    $ranked     = $brands->sortBy(fn ($b) => [$b->sort_order > 0 ? 0 : 1, (int) $b->sort_order, mb_strtolower($b->name)])->values();
    $topNames   = $brands->filter(fn ($b) => $b->sort_order > 0)->sortBy('sort_order')->take(6)->pluck('name')->implode(', ');
    $seoDesc    = 'Browse all ' . $total . ' IT brands supplied in Dubai, UAE' . ($topNames !== '' ? ', including ' . $topNames : '')
                . '. Genuine products with UAE delivery. Request a quote from ' . $seoCompany . '.';

    $graph = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Brands', 'item' => route('brands.index')],
                ],
            ],
            [
                '@type' => 'CollectionPage',
                'name' => 'IT Brands We Supply in Dubai, UAE',
                'description' => $seoDesc,
                'url' => route('brands.index'),
                'inLanguage' => 'en-AE',
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => $total,
                    'itemListElement' => $ranked->take(100)->map(fn ($b, $i) => [
                        '@type' => 'ListItem',
                        'position' => $i + 1,
                        'name' => $b->name,
                        'url' => route('brands.show', $b),
                    ])->all(),
                ],
            ],
        ],
    ];
    $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
@endphp
@extends('frontend.layouts.app')

@section('title', 'All IT Brands We Supply in Dubai, UAE | ' . $seoCompany)
@section('meta_description', \Illuminate\Support\Str::limit($seoDesc, 158))

@section('content')

<script>
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.documentElement.classList.add('js');
    }
</script>


<div class="br-page">

    {{-- Header --}}
    <section class="br-hero">
        <div class="container br-in">
            <nav class="br-crumbs" aria-label="Breadcrumb" style="--i:0"><a href="{{ route('home') }}">Home</a> / <span aria-current="page">Brands</span></nav>
            <h1 style="--i:1">IT Brands We Supply in Dubai, UAE</h1>
            <p class="br-lede" style="--i:2">
                {{ $seoCompany }} supplies genuine IT products from brands, with delivery across the UAE.
                Choose a brand to see its products, or <a href="{{ route('contact.create') }}">contact us</a> if you cannot find the brand you need.
            </p>

            @unless($brands->isEmpty())
                {{-- Find a brand quickly --}}
                <div class="br-search" style="--i:3">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="brandFilter" placeholder="Search {{ $total }} brands..." aria-label="Search brands" autocomplete="off">
                </div>
            @endunless
        </div>
    </section>

    @if($brands->isEmpty())
        <section class="container br-body">
            <p class="text-muted mb-0">No brands are listed yet.</p>
        </section>
    @else
        {{-- A to Z jump links --}}
        <div class="br-letters-wrap">
            <nav class="container br-letters" id="brandLetters" aria-label="Jump to letter">
                @foreach($groups as $letter => $items)
                    <a href="#brands-{{ $letter === '#' ? 'other' : $letter }}">{{ $letter }}</a>
                @endforeach
            </nav>
        </div>

        <section class="container br-body">
            <div id="brandGroups">
                @foreach($groups as $letter => $items)
                    <section class="brand-letter" id="brands-{{ $letter === '#' ? 'other' : $letter }}" data-reveal>
                        <div class="br-letter-head">
                            <h2>{{ $letter }}<span class="visually-hidden"> {{ $letter === '#' ? 'Other IT brands' : 'IT brands starting with ' . $letter }}</span></h2>
                            <span>{{ $items->count() }} {{ \Illuminate\Support\Str::plural('brand', $items->count()) }}</span>
                        </div>
                        <ul class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 g-3 list-unstyled mb-0">
                            @foreach($items as $brand)
                                <li class="col brand-item" data-name="{{ \Illuminate\Support\Str::lower($brand->name) }}">
                                    <a href="{{ route('brands.show', $brand) }}" class="brand-tile br-tile bg-white w-100">
                                        <span class="br-logo">
                                            @if($brand->logo)
                                                <img src="{{ Storage::url($brand->logo) }}" alt="{{ $brand->name }} logo" loading="lazy" decoding="async">
                                            @else
                                                <span class="br-name-only">{{ $brand->name }}</span>
                                            @endif
                                        </span>
                                        <span class="br-cap">
                                            @if($brand->logo)<span class="br-cap-name">{{ $brand->name }}</span>@endif
                                           
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            <p class="br-none d-none" id="brandNone">No brand matches your search.</p>
        </section>

        {{-- Closing call to action --}}
        <section class="br-cta">
            <div class="container">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8" data-reveal>
                        <h2>Cannot find your brand?</h2>
                        <p class="mb-0">Send us the brand, model or part number with the quantity you need. We check whether we can supply it and reply with pricing and availability.</p>
                    </div>
                    <div class="col-lg-4 text-lg-end" data-reveal style="--d:.1s">
                        <a href="{{ route('quote-request.create') }}" class="btn btn-brand btn-lg me-2 mb-2">Request a Quote</a>
                        <a href="{{ route('contact.create') }}" class="btn btn-outline-light btn-lg mb-2">Contact us</a>
                    </div>
                </div>
            </div>
        </section>
    @endif

</div>

<script type="application/ld+json">{!! json_encode($graph, $jsonFlags) !!}</script>

<script>
(function () {
    // Keep the A to Z bar just under the sticky header
    function setHeaderHeight() {
        var h = document.querySelector('.site-header');
        if (h) document.documentElement.style.setProperty('--header-h', h.offsetHeight + 'px');
    }
    setHeaderHeight();
    window.addEventListener('resize', setHeaderHeight);
    window.addEventListener('load', setHeaderHeight);

    // Reveal each letter group as it scrolls into view
    var reveals = document.querySelectorAll('.br-page [data-reveal]');
    if (!document.documentElement.classList.contains('js') || !('IntersectionObserver' in window)) {
        reveals.forEach(function (el) { el.classList.add('in'); });
    } else {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
            });
        }, { threshold: 0.08, rootMargin: '0px 0px -4% 0px' });
        reveals.forEach(function (el) { io.observe(el); });
    }

    var input = document.getElementById('brandFilter');
    if (!input) return;

    var items = document.querySelectorAll('.brand-item'),
        groups = document.querySelectorAll('.brand-letter'),
        none = document.getElementById('brandNone'),
        letterLinks = {};
    document.querySelectorAll('#brandLetters a').forEach(function (a) { letterLinks[a.getAttribute('href').slice(1)] = a; });

    // Search: same behaviour as before, and letters with no match are dimmed
    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase(), shown = 0;
        items.forEach(function (li) {
            var hit = q === '' || li.dataset.name.indexOf(q) !== -1;
            li.classList.toggle('d-none', !hit);
            if (hit) shown++;
        });
        groups.forEach(function (g) {
            var any = !!g.querySelector('.brand-item:not(.d-none)');
            g.classList.toggle('d-none', !any);
            if (letterLinks[g.id]) letterLinks[g.id].classList.toggle('is-off', !any);
        });
        none.classList.toggle('d-none', shown !== 0);
    });

    // Highlight the letter you are reading
    if ('IntersectionObserver' in window) {
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (!e.isIntersecting) return;
                Object.keys(letterLinks).forEach(function (k) { letterLinks[k].classList.toggle('active', k === e.target.id); });
            });
        }, { rootMargin: '-25% 0px -65% 0px' });
        groups.forEach(function (g) { spy.observe(g); });
    }
})();
</script>
@endsection