@php
    $company = \App\Models\Setting::get('company_name', config('app.name'));
    $address = \App\Models\Setting::get('address', 'UAE | Dubai');
    $email   = \App\Models\Setting::get('email', 'info@example.com');
    $phone   = \App\Models\Setting::get('phone', '+971 00 000 0000');
    $tel     = preg_replace('/[^\d+]/', '', $phone);
    // "IT Supplier in Dubai" -> "IT Supplier", so sentences do not repeat "in Dubai".
    $short   = trim(preg_replace('/\s+in\s+Dubai\s*$/i', '', (string) $company)) ?: $company;

    $pageTitle = 'About ' . $company . ' | IT Supplier in Dubai, UAE';
    $pageDesc  = \Illuminate\Support\Str::limit(
        $short . ' is a Dubai IT products supplier. Laptops, servers, storage, networking, gaming and more for businesses and individuals across the UAE. Request a quotation.',
        158
    );

    // Photos: put files in public/images/about/ (hero.jpg, story.jpg, gallery-1.jpg, gallery-2.jpg, gallery-3.jpg).
    // hero and story fall back to SVG illustrations; the gallery only shows when its files exist.
    $img      = fn ($f) => file_exists(public_path("images/about/$f")) ? asset("images/about/$f") : null;
    $heroImg  = $img('hero.jpg');
    $storyImg = $img('story.jpg');
    $gallery  = array_values(array_filter([$img('gallery-1.jpg'), $img('gallery-2.jpg'), $img('gallery-3.jpg')]));

    $brands = $brands ?? (class_exists(\App\Models\Brand::class)
        ? \App\Models\Brand::orderBy('name')->limit(20)->get()
        : collect());
    $reps = $brands->count() ? (int) ceil(8 / $brands->count()) : 0;

    // Figures are editable in Settings. Check them before launch.
    $facts = [];
    foreach ([
        [\App\Models\Setting::get('about_years', '10+'),      'Years in the market'],
        [\App\Models\Setting::get('about_brands', '500+'),     'Global brands'],
        [\App\Models\Setting::get('about_products', '10000+'), 'Products available'],
        [\App\Models\Setting::get('about_customers', '5000+'), 'Business customers'],
    ] as [$raw, $label]) {
        $ok = preg_match('/^(\D*)([\d,]+)(.*)$/', (string) $raw, $m);
        $facts[] = [
            'pre' => $ok ? $m[1] : '',
            'to'  => $ok ? (int) str_replace(',', '', $m[2]) : null,
            'suf' => $ok ? $m[3] : '',
            'raw' => $raw,
            'label' => $label,
        ];
    }

    $datasheet = [
        ['Based in',           'Dubai, United Arab Emirates'],
        ['Markets served',     'Dubai, Abu Dhabi, Sharjah and other UAE locations'],
        ['Customers',          'Businesses, enterprises, government entities, IT resellers, system integrators and individual buyers'],
        ['Product range',      'Computers, laptops, servers, storage, networking, gaming, AV, security, software, components and accessories'],
        ['Order requirements', 'Single-unit enquiries, bulk purchases and project procurement'],
        ['Supply approach',    'Product sourcing, competitive quotations and order coordination'],
        ['Delivery',           'UAE-wide delivery arrangements, subject to confirmation'],
    ];

    $cats = [
        ['bi-laptop',         'Laptops and Business Computing',        'Business laptops, professional notebooks, mobile workstations, rugged laptops, all-in-one computers, desktop PCs and mini PCs for offices, corporate teams, education and everyday productivity.'],
        ['bi-hdd-rack',       'Servers and Workstations',              'Rack servers, tower servers, enterprise workstations, server accessories, processors, memory, RAID controllers and infrastructure hardware for business applications, virtualisation and data processing.'],
        ['bi-device-hdd',     'Storage and Data Management',           'Enterprise HDDs and SSDs, NAS and DAS storage devices, external drives, backup storage, memory cards, USB storage and data protection hardware for personal, business and enterprise requirements.'],
        ['bi-router',         'Networking and Infrastructure',         'Routers, managed and unmanaged switches, wireless access points, firewalls, network adapters, SFP modules, transceivers, structured cabling and networking accessories for reliable business connectivity.'],
        ['bi-motherboard',    'Computer Components and PC Hardware',   'Processors, motherboards, graphics cards, RAM, power supplies, PC cases, CPU coolers, liquid cooling systems, expansion cards and other components for custom-built computers and upgrades.'],
        ['bi-controller',     'Gaming Products and Accessories',       'Gaming laptops, gaming desktops, graphics cards, gaming monitors, mechanical keyboards, gaming mice, headsets, controllers, gaming chairs, PC cases, cooling products, streaming accessories and gaming peripherals.'],
        ['bi-display',        'Monitors and Professional Displays',    'Business monitors, gaming monitors, 4K displays, professional monitors, interactive displays, digital signage and commercial display solutions for offices, creative professionals, gaming and presentation environments.'],
        ['bi-projector',      'Audio Visual and Collaboration',        'Projectors, conference cameras, webcams, professional microphones, speakers, video conferencing systems, wireless presentation systems, meeting room equipment and collaboration accessories.'],
        ['bi-printer',        'Printers, Scanners and Office Equipment','Laser printers, inkjet printers, multifunction printers, document scanners, barcode printers, toner cartridges, ink supplies and office printing accessories.'],
        ['bi-battery-charging','Power Solutions and UPS',              'Online UPS systems, line-interactive UPS, rack-mounted UPS, power distribution units, surge protection, power adapters, chargers and backup power accessories.'],
        ['bi-camera-video',   'CCTV and Security Systems',             'IP cameras, CCTV cameras, NVRs, DVRs, access control systems, surveillance storage, video intercoms and security accessories for homes, offices, retail and commercial facilities.'],
        ['bi-shield-lock',    'Software and Cybersecurity',            'Endpoint protection, antivirus software, business applications, operating systems, security solutions, backup software, network protection and IT management products, subject to licensing and availability.'],
        ['bi-keyboard',       'Computer Accessories and Peripherals',  'Keyboards, mice, docking stations, USB hubs, laptop bags, adapters, cables, headsets, webcams, laptop stands and everyday computer accessories.'],
        ['bi-upc-scan',       'POS and Barcode Solutions',             'POS terminals, barcode scanners, receipt printers, label printers, cash drawers, barcode accessories and retail technology equipment.'],
        ['bi-telephone',      'Telephony and Communication',           'IP phones, VoIP devices, business headsets, communication accessories and related products for office and enterprise communication.'],
    ];

    $serve = [
        ['bi-shop',        'Small Offices and Startups',               'Set up your workplace with business laptops, desktop computers, monitors, printers, networking devices, UPS systems and essential accessories. Choose equipment according to your team size, daily workload and budget.'],
        ['bi-buildings',   'Corporate Offices and Enterprises',        'Source business computing devices, enterprise servers, storage systems, managed networking equipment, cybersecurity products, professional displays and collaboration systems for larger IT environments.'],
        ['bi-diagram-3',   'IT Resellers and System Integrators',      'Find product options across multiple brands and categories for customer projects, hardware requirements, system upgrades and procurement enquiries.'],
        ['bi-controller',  'Gaming Enthusiasts and Professional Gamers','Explore gaming PCs, graphics cards, gaming laptops, monitors, mechanical keyboards, gaming mice, headsets, controllers, cooling systems and streaming accessories for different performance and budget requirements.'],
        ['bi-mortarboard', 'Schools and Educational Institutions',     'Source laptops, desktops, interactive displays, projectors, printers, networking devices and classroom technology for educational environments.'],
        ['bi-cart',        'Retail, Hospitality and Commercial Businesses','Find POS systems, barcode scanners, receipt printers, CCTV cameras, access control equipment, networking devices and business computing products.'],
        ['bi-server',      'Server Rooms and Data Infrastructure Projects','Explore rack servers, tower servers, enterprise storage, NAS devices, switches, firewalls, UPS systems, racks and related infrastructure hardware.'],
        ['bi-house',       'Home Users and Individual Buyers',         'Find laptops, desktop computers, monitors, storage devices, printers, gaming accessories, keyboards, mice, headsets and everyday technology products.'],
    ];

    $steps = [
        ['Share Your Requirement',        'Send us the product name, model number, SKU, part number, quantity or technical specifications you need.'],
        ['Explore Suitable Options',      'We help identify relevant products and configurations based on your application, compatibility requirements and budget.'],
        ['Receive a Quotation',           'Get pricing and availability information for your requested products, subject to supplier confirmation.'],
        ['Confirm Your Order',            'Once the product, quantity, pricing and applicable terms are agreed, proceed with order confirmation.'],
        ['Supply and Delivery Coordination','We coordinate fulfilment and delivery according to the confirmed order and destination.'],
    ];

    $commitments = [
        ['bi-grid',        'Wide Product Selection',                  'Access a broad range of IT hardware, computer products, enterprise equipment, gaming accessories, AV systems and technology products through one supplier.'],
        ['bi-cash-stack',  'Competitive IT Product Pricing',          'We work to source suitable products through available manufacturer and distribution channels, helping customers obtain competitive quotations for individual purchases, bulk orders and business projects.'],
        ['bi-tags',        'Multiple Brands and Product Options',     'Explore products from established global technology brands across computing, networking, servers, storage, gaming, displays, security and accessories.'],
        ['bi-briefcase',   'Business and Enterprise Procurement',     'From a small office computer requirement to a complete server room or network infrastructure project, we help customers source equipment according to their technical and budget requirements.'],
        ['bi-lightbulb',   'Product Selection Assistance',            'Not sure which model, configuration or specification is right? Share your requirements and our team can help identify suitable product options for your application.'],
        ['bi-truck',       'UAE Supply and Delivery Coordination',    'We coordinate product supply and delivery requirements for customers across Dubai and other UAE locations, subject to stock, destination and order confirmation.'],
        ['bi-patch-check', 'Genuine Product and Warranty Information','We aim to source genuine products through reliable supply channels. Warranty coverage, regional eligibility and after-sales terms depend on the manufacturer, product and confirmed supply channel.'],
    ];

    $faqs = [
        ['What products does ' . $short . ' provide in Dubai?',
         $short . ' provides a wide range of IT hardware and technology products in Dubai and across the UAE. Our product categories include laptops, desktops, workstations, servers, storage devices, networking equipment, computer components, gaming products, monitors, printers, UPS systems, CCTV equipment, audio visual products, software, peripherals and IT accessories.'],
        ['Do you supply IT products for businesses and large enterprises?',
         'Yes. We support IT product enquiries for small businesses, corporate offices, enterprises, government organisations, educational institutions, IT resellers and system integrators. Requirements can include business computers, enterprise servers, storage infrastructure, networking equipment, cybersecurity products and complete IT hardware procurement.'],
        ['Can I purchase gaming products from ' . $short . '?',
         'Yes. Our gaming product range includes gaming laptops, gaming desktops, graphics cards, gaming monitors, mechanical keyboards, gaming mice, gaming headsets, controllers, PC cases, cooling systems, gaming accessories and streaming equipment. Product availability and pricing depend on the requested model and supply channel.'],
        ['Do you supply enterprise servers and storage solutions in Dubai?',
         'We handle enquiries for rack servers, tower servers, enterprise workstations, NAS and DAS storage devices, HDDs, SSDs, server memory, RAID controllers, storage accessories and related infrastructure products. Share your preferred brand, model or workload requirements to receive suitable product options.'],
        ['Which IT brands are available?',
         'We source products across multiple recognised technology brands in computing, servers, networking, storage, gaming, displays, peripherals, security and AV equipment. Brand and model availability can vary depending on stock, distribution channels and regional supply. Contact us with your preferred brand or part number for confirmation.'],
        ['Do you offer competitive prices for IT products in Dubai?',
         'We aim to provide competitive quotations by sourcing products through available supply and distribution channels. Pricing depends on the brand, model, specifications, quantity, stock availability and applicable warranty terms. Contact us for an updated quotation for your required products.'],
        ['Can I request a quotation for bulk IT equipment?',
         'Yes. You can request quotations for bulk purchases, office deployments, corporate procurement, IT infrastructure upgrades and project-based requirements. Send us your product list, quantities, preferred brands and delivery location so that we can review the requirement.'],
        ['Can I order a single laptop or computer?',
         'Yes. You can enquire about individual products as well as bulk orders. Share the product model, specifications or your intended use, and we can check available options and provide a quotation.'],
        ['Do your products include manufacturer warranty?',
         'Warranty coverage depends on the product, manufacturer, regional eligibility and confirmed supply channel. We recommend confirming the warranty duration, coverage, service location and applicable terms before placing an order.'],
        ['Do you deliver IT products outside Dubai?',
         'We can coordinate delivery enquiries for locations across the UAE, including Abu Dhabi, Sharjah, Ajman, Ras Al Khaimah, Fujairah and Umm Al Quwain. Delivery availability, charges and timelines depend on the product, destination and order requirements.'],
        ['Can you help me choose the right laptop, server or networking equipment?',
         'Yes. Share your intended application, number of users, required software, performance expectations and budget. Our team can help identify suitable product options and configurations for your business, office, gaming or infrastructure requirements.'],
        ['Can you source products that are not listed on your website?',
         'Yes. If you cannot find a particular product, send us its brand, model number, SKU, manufacturer part number or technical specifications. We can review the sourcing requirement and check availability through our supply channels.'],
        ['Do you supply networking and cybersecurity equipment?',
         'We handle enquiries for routers, managed switches, wireless access points, firewalls, network adapters, SFP modules, transceivers, structured cabling, endpoint security and related networking and cybersecurity products. The correct product depends on your network size, security requirements and existing infrastructure.'],
        ['Do you provide gaming accessories and PC components?',
         'Yes. Our product enquiries cover processors, motherboards, graphics cards, RAM, SSDs, PC cases, power supplies, CPU coolers, gaming keyboards, mice, headsets, controllers, monitors and other PC gaming accessories. Compatibility should be checked against your existing system before ordering.'],
        ['How can I request an IT product quotation?',
         'You can submit an enquiry through our website contact form or contact our sales team. Include the product name, brand, model number or part number, required quantity and delivery location. For project enquiries, attach your BOQ or complete product list to help us review your requirements.'],
        ['Does ' . $short . ' support complete office IT setup requirements?',
         'We can help source the equipment required for an office setup, including laptops, desktops, monitors, printers, networking devices, routers, switches, UPS systems, storage devices, keyboards, mice and other accessories. Share your employee count, office requirements and budget for suitable product suggestions.'],
    ];

    $pageUrl = url()->current();
    $graph = [
        '@context' => 'https://schema.org',
        '@graph' => [
            array_filter([
                '@type'     => 'LocalBusiness',
                '@id'       => url('/') . '#organization',
                'name'      => $company,
                'url'       => url('/'),
                'description' => $pageDesc,
                'email'     => $email,
                'telephone' => $phone,
                'image'     => $heroImg,
                'address'   => ['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressLocality' => 'Dubai', 'addressCountry' => 'AE'],
                'areaServed' => ['@type' => 'Country', 'name' => 'United Arab Emirates'],
                'knowsAbout' => ['Laptops and desktops', 'Servers and workstations', 'Storage', 'Networking equipment', 'Gaming products', 'Monitors and displays', 'Audio visual equipment', 'Printers', 'UPS and power solutions', 'CCTV and security', 'Cybersecurity software', 'IT accessories'],
                'hasOfferCatalog' => [
                    '@type' => 'OfferCatalog',
                    'name'  => 'IT products',
                    'itemListElement' => array_map(fn ($c) => ['@type' => 'OfferCatalog', 'name' => $c[1], 'description' => $c[2]], $cats),
                ],
            ]),
            [
                '@type' => 'AboutPage',
                '@id'   => $pageUrl . '#webpage',
                'url'   => $pageUrl,
                'name'  => $pageTitle,
                'description' => $pageDesc,
                'about' => ['@id' => url('/') . '#organization'],
                'breadcrumb' => ['@id' => $pageUrl . '#breadcrumb'],
            ],
            [
                '@type' => 'BreadcrumbList',
                '@id'   => $pageUrl . '#breadcrumb',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',     'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'About us', 'item' => $pageUrl],
                ],
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($f) => [
                    '@type' => 'Question',
                    'name'  => $f[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
                ], $faqs),
            ],
        ],
    ];
    $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
@endphp
@extends('frontend.layouts.app')

@section('title', $pageTitle)
@section('meta_description', $pageDesc)

{{-- Needs @stack('head') before </head> in the layout. --}}
@push('head')
<link rel="canonical" href="{{ $pageUrl }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $company }}">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ $pageDesc }}">
<meta property="og:url" content="{{ $pageUrl }}">
@if($heroImg)<meta property="og:image" content="{{ $heroImg }}">@endif
<meta name="twitter:card" content="{{ $heroImg ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $pageTitle }}">
<meta name="twitter:description" content="{{ $pageDesc }}">
@endpush

@section('content')



<script>
    // Scroll-reveal styles only apply when this runs and motion is allowed.
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.documentElement.classList.add('js');
    }
</script>



<div class="about">

    <style>
        /* Catalogue grid: one ruled container, each cell fills on hover */
        .cat-grid { display: grid; grid-template-columns: 1fr; gap: 1px; background: var(--line); border: 1px solid var(--line); border-radius: 14px; overflow: hidden; }
        .cat-cell { position: relative; padding: 1.6rem 1.6rem 1.75rem; background: #fff; transition: background-color .3s var(--ease); }
        .cat-cell::before { content: ""; position: absolute; left: 0; top: 0; width: 100%; height: 3px; background: var(--red); transform: scaleX(0); transform-origin: left; transition: transform .45s var(--ease); }
        .cat-cell h3 { margin: 0 0 .5rem; font-size: 1.05rem; transition: color .3s; }
        .cat-cell p { margin: 0; font-size: .92rem; transition: color .3s; }
        .cat-cell:hover { background: var(--red); }
        .cat-cell:hover::before { transform: scaleX(1); background: var(--brand-on, #fff); }
        .cat-cell:hover h3, .cat-cell:hover p { color: var(--brand-on, #fff); }
        @media (min-width: 768px) { .cat-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (min-width: 992px) { .cat-grid { grid-template-columns: repeat(3, 1fr); } }

        /* Customer panels on the dark band */
        .aud-panel { height: 100%; padding: 1.5rem; border: 1px solid var(--line-dark); border-radius: 12px; background: rgba(255, 255, 255, .03); transition: border-color .3s, background-color .3s, transform .35s var(--ease); }
        .aud-panel h3 { margin: 0 0 .6rem; font-size: 1.05rem; color: #fff; transition: color .3s; }
        .aud-panel p { margin: 0; font-size: .93rem; transition: color .3s; }
        .aud-panel:hover { border-color: var(--red); background: var(--red); transform: translateY(-4px); }
        .aud-panel:hover h3, .aud-panel:hover p { color: var(--brand-on, #fff); }

        /* Why choose us: one list container, rows highlight on hover */
        .why { background: #fff; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; }
        .why-row { position: relative; display: grid; gap: .35rem; padding: 1.3rem 1.5rem 1.3rem 1.75rem; border-top: 1px solid var(--line); transition: background-color .25s; }
        .why-row:first-child { border-top: 0; }
        .why-row::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--red); transform: scaleY(0); transform-origin: center; transition: transform .3s var(--ease); }
        .why-row:hover { background: #f6f7f9; }
        .why-row:hover::before { transform: scaleY(1); }
        .why-row h3 { margin: 0; font-size: 1.05rem; }
        .why-row p { margin: 0; font-size: .95rem; max-width: none; }
        @media (min-width: 768px) { .why-row { grid-template-columns: 16rem 1fr; gap: 2.5rem; align-items: baseline; } }

        @media (prefers-reduced-motion: reduce) { .cat-cell, .cat-cell::before, .aud-panel, .why-row, .why-row::before { transition: none; } .aud-panel:hover { transform: none; } }
    </style>

    {{-- Hero --}}
    <section class="hero dark">
        <div class="container">
            <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ url('/') }}">Home</a> / About us</nav>

            <div class="row align-items-center g-5">
                <div class="col-lg-6 hero-in">
                    <h1 style="--i:0">Your Complete IT Products Supplier in Dubai, UAE</h1>
                    <p class="lede mb-3" style="--i:1">
                        {{ $short }} is a Dubai-based IT products and hardware supplier serving businesses,
                        corporate organisations, government entities, IT resellers, system integrators and
                        individual customers across the UAE.
                    </p>
                    <p class="mb-3" style="--i:1">
                        We source and supply a comprehensive range of IT products from leading global brands,
                        including business laptops, desktops, workstations, servers, storage solutions, networking
                        equipment, computer components, gaming products, audio visual systems, cybersecurity
                        solutions, printers, peripherals and IT accessories.
                    </p>
                    <p class="mb-4" style="--i:1">
                        Whether you need a single laptop, a complete office IT setup, enterprise server
                        infrastructure, gaming equipment or a large-scale technology procurement project, our team
                        helps you find suitable products at competitive prices.
                    </p>
                    <div style="--i:2">
                        <a href="{{ route('contact.create') }}" class="btn btn-brand btn-lg me-2 mb-2">Request a Quotation</a>
                        <a href="{{ route('products.index') }}" class="btn btn-outline-light btn-lg mb-2">Explore IT Products</a>
                    </div>
                </div>

                <div class="col-lg-6 hero-in">
                    <div class="frame" style="--i:2">
                        @if($heroImg)
                            <img src="{{ $heroImg }}" width="960" height="768" alt="IT equipment supplied by {{ $company }} in Dubai" fetchpriority="high" decoding="async">
                        @else
                            {{-- Fallback illustration: server rack --}}
                            <div class="art" style="background:#0e141b;">
                                <svg viewBox="0 0 520 420" role="img" aria-label="Server rack illustration">
                                    <path d="M170 380 C90 380 90 300 40 300" fill="none" style="stroke:var(--brand-red,#e4002b)" stroke-width="5" stroke-linecap="round"/>
                                    <path d="M350 330 C430 330 430 250 490 250" fill="none" stroke="#3a4655" stroke-width="5" stroke-linecap="round"/>
                                    <rect x="170" y="22" width="180" height="376" rx="8" fill="#10161e" stroke="#2b3644" stroke-width="2"/>
                                    @foreach(range(0, 6) as $i)
                                        @php $y = 38 + $i * 50; @endphp
                                        <rect x="182" y="{{ $y }}" width="156" height="42" rx="3" fill="#18212b" stroke="#2b3644"/>
                                        <circle class="led" cx="194" cy="{{ $y + 21 }}" r="3" style="fill:var(--brand-red,#e4002b);animation-delay:{{ $i * .37 }}s"/>
                                        <circle class="led" cx="206" cy="{{ $y + 21 }}" r="3" fill="#cdd6df" style="animation-delay:{{ $i * .53 }}s"/>
                                        @foreach(range(0, 6) as $p)
                                            <rect x="{{ 226 + $p * 15 }}" y="{{ $y + 15 }}" width="10" height="12" rx="1.5" fill="#3a4655"/>
                                        @endforeach
                                    @endforeach
                                </svg>
                            </div>
                        @endif
                        <span class="chip a"><i class="bi bi-patch-check"></i> Genuine products</span>
                        <span class="chip b">Manufacturer warranty</span>
                    </div>
                </div>
            </div>

            <dl class="stats">
                @foreach($facts as $f)
                    <div data-reveal style="--d: {{ $loop->index * .1 }}s">
                        <dt>{{ $f['label'] }}</dt>
                        <dd>
                            @if($f['to'] !== null)
                                {{ $f['pre'] }}<span class="count" data-to="{{ $f['to'] }}">{{ number_format($f['to']) }}</span>{{ $f['suf'] }}
                            @else
                                {{ $f['raw'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    {{-- Brands --}}
    @if($brands->count())
        <section class="brands" aria-label="Brands in our catalogue">
            <div class="container"><p class="brands-title">Brands in our catalogue</p></div>
            <div class="marquee">
                <div class="marquee-track">
                    @for($half = 0; $half < 2; $half++)
                        <ul @if($half) aria-hidden="true" @endif>
                            @for($r = 0; $r < $reps; $r++)
                                @foreach($brands as $brand)<li>{{ $brand->name }}</li>@endforeach
                            @endfor
                        </ul>
                    @endfor
                </div>
            </div>
        </section>
    @endif

    {{-- Story --}}
    <section class="sec">
        <style>
            .story-visual { position: relative; height: 100%; min-height: 340px; border-radius: 18px; overflow: hidden; background: var(--ink); isolation: isolate; box-shadow: 0 34px 60px -38px rgba(7, 19, 49, .65); }
            .story-visual::before { content: ""; position: absolute; inset: 0; z-index: 0; background-image: linear-gradient(rgba(255,255,255,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.05) 1px, transparent 1px); background-size: 38px 38px; -webkit-mask-image: radial-gradient(ellipse at center, #000 35%, transparent 85%); mask-image: radial-gradient(ellipse at center, #000 35%, transparent 85%); }
            .story-visual::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 4px; background: var(--red); z-index: 3; }
            .story-photo { position: absolute; inset: 0; z-index: 1; width: 100%; height: 100%; object-fit: cover; }
            .story-art { position: absolute; inset: 0; z-index: 1; display: flex; align-items: center; justify-content: center; padding: clamp(1.5rem, 4vw, 3rem); }
            .story-art svg { display: block; width: 100%; height: auto; max-height: 100%; }
            .story-lead { font-size: 1.15rem; color: var(--ink) !important; }
            .story-focus { margin-top: clamp(2rem, 5vw, 3.25rem); padding: clamp(1.5rem, 3vw, 2.25rem); background: var(--mist); border-radius: 16px; }
            .story-quote { margin: 0; max-width: none !important; padding-left: 1.25rem; border-left: 4px solid var(--red); font-size: clamp(1.15rem, 2vw, 1.45rem); font-weight: 600; line-height: 1.45; color: var(--ink) !important; }
            .story-facts { list-style: none; margin: clamp(1.5rem, 4vw, 2.25rem) 0 0; padding: 0; display: grid; gap: 1rem; grid-template-columns: repeat(2, 1fr); }
            .story-facts > div { padding: 1.15rem 1.25rem; background: #fff; border: 1px solid var(--line); border-radius: 12px; transition: transform .35s var(--ease), box-shadow .35s var(--ease), border-color .35s; }
            .story-facts > div:hover { transform: translateY(-4px); border-color: #cfd5db; box-shadow: 0 24px 40px -28px rgba(7, 19, 49, .4); }
            .story-facts dt { margin-bottom: .35rem; font-size: .85rem; font-weight: 600; color: var(--brand-text, var(--brand-red)); }
            .story-facts dd { margin: 0; font-size: .95rem; font-weight: 500; line-height: 1.45; color: var(--ink); }
            .story-facts .go { display: flex; flex-direction: column; justify-content: center; background: var(--ink); border-color: var(--ink); }
            .story-facts .go:hover { border-color: var(--ink); }
            .story-facts .go span { color: #cfd6e4; font-size: .9rem; line-height: 1.45; }
            .story-facts .go a { display: inline-block; margin-top: .6rem; font-weight: 700; color: var(--red) !important; text-decoration: underline; text-underline-offset: 4px; text-decoration-thickness: 2px; }
            .story-facts .go a:hover { color: #fff !important; }
            @media (max-width: 575.98px) { .story-facts { grid-template-columns: 1fr; } }
            @media (min-width: 992px) { .story-facts { grid-template-columns: repeat(4, 1fr); } .story-visual { min-height: 460px; } }
        </style>
        <div class="container">
            <div class="row g-4 g-lg-5 align-items-stretch">
                <div class="col-lg-6" data-reveal>
                    <div class="story-visual">
                        @if($storyImg)
                            <img class="story-photo" src="{{ $storyImg }}" width="960" height="720" loading="lazy" decoding="async" alt="Products prepared for dispatch by {{ $company }}">
                        @else
                            {{-- Fallback illustration: network switch with patch cables --}}
                            <div class="story-art">
                                <svg viewBox="0 0 480 360" role="img" aria-label="Network switch illustration">
                                    <rect x="40" y="110" width="400" height="96" rx="8" fill="#14275a" stroke="#2d4180" stroke-width="2"/>
                                    @foreach(range(0, 11) as $p)
                                        <rect x="{{ 64 + $p * 30 }}" y="128" width="20" height="22" rx="2" fill="#3b4f8f"/>
                                        <rect x="{{ 64 + $p * 30 }}" y="162" width="20" height="22" rx="2" fill="#3b4f8f"/>
                                    @endforeach
                                    <circle class="led" cx="420" cy="124" r="3.5" fill="#d7dde4"/>
                                    <circle class="led" cx="420" cy="136" r="3.5" style="fill:var(--brand-red,#e4002b);animation-delay:.8s"/>
                                    <path d="M74 150 C74 250 160 250 160 296" fill="none" style="stroke:var(--brand-red,#e4002b)" stroke-width="5" stroke-linecap="round"/>
                                    <path d="M134 184 C134 260 250 240 250 296" fill="none" stroke="#9aa1ab" stroke-width="5" stroke-linecap="round"/>
                                    <path d="M254 150 C254 230 340 250 340 296" fill="none" stroke="#e7ebf0" stroke-width="5" stroke-linecap="round"/>
                                    <path d="M374 184 C374 240 410 250 410 296" fill="none" stroke="#9aa1ab" stroke-width="5" stroke-linecap="round"/>
                                </svg>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="col-lg-6 d-flex flex-column justify-content-center" data-reveal style="--d:.12s">
                    <h2>A Dubai IT Supplier for Business, Enterprise and Technology Needs</h2>
                    <p class="story-lead">
                        {{ $short }} brings together a wide range of IT hardware, computer products, networking
                        equipment, enterprise infrastructure and technology solutions under one platform.
                    </p>
                    <p>
                        We work with businesses, corporate procurement teams, government organisations, IT resellers,
                        system integrators, educational institutions and individual buyers who need reliable access to
                        genuine IT products from established manufacturers and supply channels.
                    </p>
                    <p class="mb-0">
                        Our product portfolio covers everyday computing requirements as well as specialised technology
                        needs, from business laptops and desktop computers to enterprise servers, data storage,
                        networking infrastructure, gaming hardware, professional displays and audio visual equipment.
                    </p>
                </div>
            </div>

            <div class="story-focus" data-reveal>
                <div class="row g-4 align-items-center">
                    <div class="col-lg-7">
                        <p class="story-quote">
                            Our focus is simple: help customers identify the right product, compare suitable options,
                            obtain competitive quotations and source the equipment required for their projects.
                        </p>
                    </div>
                    <div class="col-lg-5">
                        <p class="mb-0">
                            We support both individual product enquiries and bulk or project-based procurement, with
                            delivery arrangements available across the UAE, subject to order requirements.
                        </p>
                    </div>
                </div>
            </div>

            <dl class="story-facts" data-reveal>
                @foreach($datasheet as [$k, $v])
                    <div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>
                @endforeach
                <div class="go">
                    <span>Tell us what you need and we will reply with a quotation.</span>
                    <a href="{{ route('quote-request.create') }}">Request a quotation</a>
                </div>
            </dl>
        </div>
    </section>

    {{-- What we supply --}}
    <section class="sec mist">
        <div class="container">
            <div class="sec-head" data-reveal>
                <h2>Complete IT Hardware and Technology Products from Leading Brands</h2>
                <p class="mb-0">
                    Explore IT products for business operations, enterprise infrastructure, professional
                    environments, gaming setups and everyday computing requirements.
                </p>
            </div>
            <div class="cat-grid" data-reveal>
                @foreach($cats as [$icon, $title, $text])
                    <article class="cat-cell">
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                    </article>
                @endforeach
            </div>
            <div class="mt-5" data-reveal>
                <a href="{{ route('products.index') }}" class="btn btn-brand btn-lg">Browse all IT products</a>
            </div>
        </div>
    </section>

    {{-- Who we supply --}}
    <section class="sec dark  hm-grid">
        <div class="container">
            <div class="sec-head" data-reveal>
                <h2>IT Products and Solutions for Every Type of Customer</h2>
            </div>
            <div class="row g-3">
                @foreach($serve as [$icon, $title, $text])
                    <div class="col-md-6 col-lg-3" data-reveal style="--d: {{ ($loop->index % 4) * .1 }}s">
                        <div class="aud-panel">
                            <h3>{{ $title }}</h3>
                            <p>{{ $text }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Process --}}
    <section class="sec">
        <div class="container">
            <div class="sec-head" data-reveal>
                <h2>From Product Enquiry to IT Equipment Supply</h2>
            </div>
            <style>
                @media (min-width: 768px) { .steps { grid-template-columns: repeat(5, 1fr); gap: 1.25rem; } }
            </style>
            <ol class="steps" data-reveal>
                @foreach($steps as [$title, $text])
                    <li style="--d: {{ $loop->index * .15 }}s"><strong>{{ $title }}</strong><span>{{ $text }}</span></li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Commitments --}}
    <section class="sec mist">
        <div class="container">
            <div class="sec-head" data-reveal>
                <h2>Why Choose {{ $short }} for IT Products in Dubai?</h2>
            </div>
            <div class="why" data-reveal>
                @foreach($commitments as [$icon, $title, $text])
                    <div class="why-row">
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Gallery: appears when gallery-1..3.jpg exist --}}
    @if(count($gallery))
        <section class="sec">
            <div class="container">
                <div class="sec-head" data-reveal><h2>Gallery</h2></div>
                <div class="row g-3">
                    @foreach($gallery as $i => $src)
                        <div class="col-md-4" data-reveal style="--d: {{ $i * .1 }}s">
                            <span class="gal"><img src="{{ $src }}" width="800" height="600" loading="lazy" decoding="async" alt="{{ $company }} gallery photo {{ $i + 1 }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- FAQ --}}
    <section class="sec {{ count($gallery) ? 'mist' : '' }}">
        <div class="container">
            <div class="row g-5">
                <div class="col-lg-4" data-reveal>
                    <h2>Frequently Asked Questions</h2>
                    <p>Cannot find your answer? <a href="{{ route('contact.create') }}" style="color:var(--red);font-weight:600;">Contact our team</a>.</p>
                </div>
                <div class="col-lg-8" data-reveal style="--d:.1s">
                    <div class="faq">
                        @foreach($faqs as [$q, $a])
                            <details>
                                <summary>{{ $q }}</summary>
                                <p>{{ $a }}</p>
                            </details>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Contact --}}
    <section class="sec dark cta">
        <div class="container">
            <div class="row g-5 align-items-center">
                <div class="col-lg-6" data-reveal>
                    <h2>Looking for IT Products at Competitive Prices in Dubai?</h2>
                    <p class="mb-3">
                        Whether you need a business laptop, gaming setup, enterprise server, networking equipment,
                        storage device, AV system or a complete IT procurement solution, {{ $short }} is ready to assist.
                    </p>
                    <p class="mb-4">
                        Send us your product list, model numbers or project requirements. Our team will review your
                        enquiry and provide suitable product options and a quotation.
                    </p>
                    <a href="{{ route('quote-request.create') }}" class="btn btn-brand btn-lg me-2 mb-2">Request a Quotation</a>
                    <a href="{{ route('contact.create') }}" class="btn btn-outline-light btn-lg mb-2">Contact Our Team</a>
                </div>
                <div class="col-lg-6" data-reveal style="--d:.12s">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="contact"><i class="bi bi-geo-alt"></i><div><small>Address</small><span>{{ $address }}</span></div></div>
                        </div>
                        <div class="col-sm-6">
                            <a class="contact" href="mailto:{{ $email }}"><i class="bi bi-envelope"></i><div><small>Email</small><span>{{ $email }}</span></div></a>
                        </div>
                        <div class="col-sm-6">
                            <a class="contact" href="tel:{{ $tel }}"><i class="bi bi-telephone"></i><div><small>Phone</small><span>{{ $phone }}</span></div></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

</div>

<script type="application/ld+json">{!! json_encode($graph, $jsonFlags) !!}</script>

<script>
    (function () {
        var root = document.documentElement;
        var reveals = document.querySelectorAll('[data-reveal]');
        var counts = document.querySelectorAll('.count');

        if (!root.classList.contains('js') || !('IntersectionObserver' in window)) {
            reveals.forEach(function (el) { el.classList.add('in'); });
            return;
        }

        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
            });
        }, { threshold: 0.15, rootMargin: '0px 0px -6% 0px' });
        reveals.forEach(function (el) { io.observe(el); });

        var co = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (!e.isIntersecting) return;
                co.unobserve(e.target);
                var el = e.target, to = parseInt(el.getAttribute('data-to'), 10), start = null, dur = 1400;
                function tick(t) {
                    if (start === null) start = t;
                    var p = Math.min((t - start) / dur, 1);
                    el.textContent = Math.round(to * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US');
                    if (p < 1) requestAnimationFrame(tick);
                }
                requestAnimationFrame(tick);
            });
        }, { threshold: 0.6 });
        counts.forEach(function (el) { co.observe(el); });
    })();
</script>

@endsection