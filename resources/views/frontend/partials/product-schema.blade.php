{{-- Structured data for a product page: BreadcrumbList always, Product only when a price is published. --}}
@php
    $psUrl   = route('products.show', $product);
    $psPrice = $product->price_type === 'on_request' ? null : ($product->sale_price ?? $product->price);
    $psImgs  = $product->images->map(fn ($i) => url(Storage::url($i->image)))->values()->all();
    $psCur   = strtoupper((string) \App\Models\Setting::get('currency', 'AED'));
    $psCur   = preg_match('/^[A-Z]{3}$/', $psCur) ? $psCur : 'AED';

    $psCrumbs = [['Home', url('/')]];
    if ($product->category) {
        $psCrumbs[] = [$product->category->name, route('categories.show', $product->category)];
    }
    $psCrumbs[] = [$product->name, $psUrl];

    $psGraph = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn ($c, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1],
                ], $psCrumbs, array_keys($psCrumbs)),
            ],
        ],
    ];

    if ($psPrice !== null && (float) $psPrice > 0) {
        $psGraph['@graph'][] = array_filter([
            '@type'       => 'Product',
            '@id'         => $psUrl . '#product',
            'name'        => $product->name,
            'description' => $seoDesc ?? null,
            'sku'         => $product->sku ?: null,
            'mpn'         => $product->model_number ?: null,
            'image'       => $psImgs ?: null,
            'brand'       => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
            'category'    => $product->category->name ?? null,
            'offers'      => [
                '@type'         => 'Offer',
                'url'           => $psUrl,
                'priceCurrency' => $psCur,
                'price'         => number_format((float) $psPrice, 2, '.', ''),
                'itemCondition' => match ($product->condition) {
                    'refurbished' => 'https://schema.org/RefurbishedCondition',
                    'used'        => 'https://schema.org/UsedCondition',
                    default       => 'https://schema.org/NewCondition',
                },
                'availability'  => match ($product->stock_status) {
                    'in_stock' => 'https://schema.org/InStock',
                    'preorder' => 'https://schema.org/PreOrder',
                    default    => 'https://schema.org/OutOfStock',
                },
            ],
        ]);
    }
@endphp
<script type="application/ld+json">{!! json_encode($psGraph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>