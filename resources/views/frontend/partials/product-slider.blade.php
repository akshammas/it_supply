{{--
    Product slider: 8 cards per slide, extra products slide sideways.
    Params: $id (unique), $eyebrow, $title, $products, optional $viewAllUrl, optional $interval (ms, default 5000)
    Slides itself every few seconds; pauses on hover, focus and touch, and when off screen.
--}}
@if($products->isNotEmpty())
@php $slides = $products->chunk(10); @endphp
@once
<style>
    /* 5 cards per row on desktop (products pages keep 4) */
    @media (min-width: 992px) {
        .lp .row > .col-lg-3 { flex: 0 0 auto; width: 20%; }
    }
</style>
@endonce
<section class="container py-5 lp" id="{{ $id }}">
    <div class="lp-head">
        <div>
            <div class="section-eyebrow">{{ $eyebrow }}</div>
            <h2 class="section-title mb-0">{{ $title }}</h2>
        </div>
        <div class="lp-tools">
            <a href="{{ $viewAllUrl ?? route('products.index') }}" class="hm-link">View all products</a>
            @if($slides->count() > 1)
                <div class="lp-arrows">
                    <button type="button" class="lp-btn lp-prev" aria-label="Previous products"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="lp-btn lp-next" aria-label="Next products"><i class="bi bi-chevron-right"></i></button>
                </div>
            @endif
        </div>
    </div>

    <div class="lp-track" tabindex="0" aria-label="{{ $title }}">
        @foreach($slides as $slide)
            <div class="lp-slide">
                <div class="row">
                    @foreach($slide as $product)
                        @include('frontend.partials.product-card', ['product' => $product])
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    @if($slides->count() > 1)
        <div class="lp-dots" role="group" aria-label="Choose a slide">
            @foreach($slides as $slide)
                <button type="button" class="lp-dot {{ $loop->first ? 'active' : '' }}" aria-label="Slide {{ $loop->iteration }}"></button>
            @endforeach
        </div>
    @endif
</section>
@if($slides->count() > 1)
<script>
    (function () {
        var root = document.getElementById(@json($id));
        if (!root) return;
        var track = root.querySelector('.lp-track');
        var prev = root.querySelector('.lp-prev');
        var next = root.querySelector('.lp-next');
        var dots = root.querySelectorAll('.lp-dot');

        function width() { return track.querySelector('.lp-slide').offsetWidth; }
        function index() { return Math.round(track.scrollLeft / width()); }
        function go(i) {
            i = Math.max(0, Math.min(dots.length - 1, i));
            track.scrollTo({ left: i * width(), behavior: 'smooth' });
        }
        function update() {
            var i = index();
            prev.disabled = i <= 0;
            next.disabled = i >= dots.length - 1;
            dots.forEach(function (d, n) { d.classList.toggle('active', n === i); });
        }
        prev.addEventListener('click', function () { go(index() - 1); });
        next.addEventListener('click', function () { go(index() + 1); });
        dots.forEach(function (d, n) { d.addEventListener('click', function () { go(n); }); });
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update();

        // Auto slide: next slide every few seconds, back to the first after the last
        var delay = {{ (int) ($interval ?? 5000) }};
        var timer = null;
        var inView = false;
        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        function advance() {
            var i = index();
            go(i >= dots.length - 1 ? 0 : i + 1);
        }
        function start() {
            if (reduceMotion || timer || !inView || document.hidden) return;
            timer = setInterval(advance, delay);
        }
        function stop() {
            clearInterval(timer);
            timer = null;
        }
        // pause while the visitor is hovering, focusing or touching the slider
        root.addEventListener('mouseenter', stop);
        root.addEventListener('mouseleave', start);
        root.addEventListener('focusin', stop);
        root.addEventListener('focusout', start);
        root.addEventListener('touchstart', stop, { passive: true });
        root.addEventListener('touchend', function () { stop(); setTimeout(start, delay); }, { passive: true });
        document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
        // only slide while the section is on screen
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                inView = entries[0].isIntersecting;
                inView ? start() : stop();
            }, { threshold: 0.3 }).observe(root);
        } else {
            inView = true;
            start();
        }
    })();
</script>
@endif
@endif