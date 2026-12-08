{{--
    BreadcrumbList structured data for category and brand pages (product pages have their own).
    Expects: $crumbs = [[name, url], ...]
--}}
@php
    $bcGraph = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(fn ($c, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1],
        ], $crumbs, array_keys($crumbs)),
    ];
@endphp
<script type="application/ld+json">{!! json_encode($bcGraph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>