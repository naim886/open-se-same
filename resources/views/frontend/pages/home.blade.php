@extends('frontend.layouts.app')

@php
    $seoHomeTitle       = trim((string) \App\Models\Setting::effective('seo.home.meta_title'));
    $seoHomeDescription = trim((string) \App\Models\Setting::effective('seo.home.meta_description'));
    $seoHomeCanonical   = trim((string) \App\Models\Setting::effective('seo.home.canonical'));
    $seoHomeContent     = \App\Support\Seo::content(\App\Models\Setting::effective('seo.home.content'));
    $seoHomeHasH1       = \App\Support\Seo::hasH1($seoHomeContent);

    $seoHomeTitle       = $seoHomeTitle ?: 'OpenSesame BD | Best treasures & miniature car in Bangladesh';
    $seoHomeDescription = $seoHomeDescription ?: 'Shop hidden treasures, rose bears and miniature cars at OpenSesame BD. Fast delivery across Bangladesh.';
@endphp

@section('title', $seoHomeTitle)
@section('meta_description', $seoHomeDescription)
@section('og_title', $seoHomeTitle)
@section('og_description', $seoHomeDescription)
@section('canonical', $seoHomeCanonical)
@section('robots', 'index, follow')

@php
    // Blocks are composed in the admin "Homepage Settings" screen. When nothing
    // is configured the controller falls back to the banner slider plus the
    // "Shop by Category" tiles, so `$blocks` is always a plain array of blocks.
    $blocks    = $blocks ?? [];
    $firstType = $blocks[0]['type'] ?? null;
    $schemaProducts = collect($blocks)->first(static fn ($block) => !empty($block['products']))['products'] ?? collect();
@endphp

@section('schema')
@php
use Spatie\SchemaOrg\Schema;

echo Schema::webPage()
    ->name($seoHomeTitle)
    ->description($seoHomeDescription)
    ->url(route('shop.home'))
    ->breadcrumb(Schema::breadcrumbList()->itemListElement([
        Schema::listItem()->position(1)->name('Home')->item(route('shop.home')),
    ]))
    ->toScript();

if ($schemaProducts->isNotEmpty()) {
    $schemaListItems = $schemaProducts->take(10)->values()->map(fn($p, $i) =>
        Schema::listItem()
            ->position($i + 1)
            ->item(
                Schema::product()
                    ->name($p->name)
                    ->url(route('shop.product', $p->slug))
                    ->image($p->primary_photo ? asset('storage/'.$p->primary_photo) : null)
                    ->offers(
                        Schema::offer()
                            ->price((float)($p->sale_price ?? $p->price ?? 0))
                            ->priceCurrency('BDT')
                    )
            )
    )->toArray();
    echo Schema::itemList()
        ->name('Top Selling Products at OpenSesame BD')
        ->itemListElement($schemaListItems)
        ->toScript();
}
@endphp
@endsection

@section('preload')
@php $firstBanner = collect($blocks)->firstWhere('type', 'banner')['banners'][0] ?? null; @endphp
@if($firstBanner && $firstBanner->image)
<link rel="preload" as="image" href="{{ asset('storage/'.$firstBanner->image) }}"
      media="(min-width: 768px)" fetchpriority="high">
@endif
@if($firstBanner && $firstBanner->mobile_image)
<link rel="preload" as="image" href="{{ asset('storage/'.$firstBanner->mobile_image) }}"
      media="(max-width: 767.98px)" fetchpriority="high">
@endif
@endsection

@section('content')

@if($firstType !== 'banner')
    @include('frontend.partials.home-seo-heading', ['contentHasH1' => $seoHomeHasH1])
@endif

@foreach($blocks as $block)
    @if($block['type'] === 'banner')
        <!-- Hero Slider -->
        <section class="hero-section">
            @if($block['banners']->count() > 0)
                <div class="swiper hero-swiper">
                    <div class="swiper-wrapper">
                        @foreach($block['banners'] as $banner)
                            <div class="swiper-slide {{ $loop->first ? 'is-active' : '' }}" aria-hidden="{{ $loop->first ? 'false' : 'true' }}">
                                @if($banner->button_url)<a href="{{ $banner->button_url }}">@endif
                                <picture class="hero-slide-media">
                                    @if($banner->mobile_image)
                                        {{-- Mobile gets its own crop regardless of DPR. A width-descriptor
                                             srcset would pick the 1920w desktop file on DPR>=2 phones. --}}
                                        <source media="(max-width: 767.98px)"
                                                srcset="{{ asset('storage/'.$banner->mobile_image) }}">
                                    @endif
                                    <img src="{{ asset('storage/'.$banner->image) }}"
                                         width="1920" height="520"
                                         alt="{{ $banner->title }}"
                                         @if($loop->first) loading="eager" fetchpriority="high" @else loading="lazy" @endif
                                         decoding="async">
                                </picture>
                                @if($banner->button_url)</a>@endif
                            </div>
                        @endforeach
                    </div>
                    <div class="swiper-pagination"></div>
                    <div class="swiper-button-next"></div>
                    <div class="swiper-button-prev"></div>
                </div>
            @else
                <div class="hero-swiper" style="background: var(--primary-gradient); display:flex; align-items:center; justify-content:center; color:#fff; text-align:center;">
                    <div>
                        <div style="font-size:32px; font-weight:800;">Welcome to OpenSesame BD</div>
                        <p style="font-size:16px; opacity:0.85; margin-top:10px;">Quality products at the best prices</p>
                        <a href="{{ route('shop.products') }}" class="btn-buy-now mt-4 d-inline-block">Shop Now</a>
                    </div>
                </div>
            @endif
        </section>

        @include('frontend.partials.home-seo-heading', ['contentHasH1' => $seoHomeHasH1])

    @elseif($block['type'] === 'category_tiles')
        <!-- Shop by Category -->
        @if($block['categories']->count() > 0)
            <section class="category-section">
                <div class="container">
                    <div class="section-title-block text-center mb-4">
                        <span class="section-subtitle-tag">Explore</span>
                        <h2 class="section-title-main">Shop by <span>Category</span></h2>
                        <p class="section-tagline">Discover our curated collections just for you</p>
                    </div>
                    <div class="category-grid">
                        @foreach($block['categories'] as $tile)
                            <a href="{{ route('shop.category', $tile->slug) }}" class="cat-card-new">
                                <div class="cat-card-inner">
                                    @if($tile->getRawOriginal('icon'))
                                        <img src="{{ $tile->icon }}" alt="{{ $tile->name }}" loading="lazy" decoding="async">
                                    @else
                                        <div class="cat-card-no-img">
                                            <i class="fas fa-tag"></i>
                                        </div>
                                    @endif
                                    <div class="cat-card-overlay">
                                        <span class="cat-card-name-new">{{ $tile->name }}</span>
                                        <span class="cat-card-shop-link">Shop Now <i class="fas fa-arrow-right"></i></span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                    <div class="text-center mt-5">
                        <a href="{{ route('shop.products') }}" class="btn-view-all-cats">Browse All Products <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                </div>
            </section>
        @endif

    @elseif($block['type'] === 'top_selling')
        <!-- Top Selling Products -->
        <section class="top-selling-strip">
            <div class="container">
                <div class="top-selling-header">
                    <div class="top-selling-label"><i class="fas fa-fire me-1"></i> {{ $block['title'] ?: 'Top Selling' }}</div>
                    <a href="{{ route('shop.products') }}" class="section-view-all">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 row-cols-xxl-5 g-3">
                    @foreach($block['products'] as $product)
                        @include('frontend.components.product-card', ['product' => $product])
                    @endforeach
                </div>
            </div>
        </section>

    @elseif($block['type'] === 'flash_sale')
        <!-- Flash Sale -->
        <section class="section-block" style="background: var(--hero-gradient); padding-top:36px; padding-bottom:36px;">
            <style>
                .flash-sale-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; margin-bottom:24px; }
                .flash-sale-title { color:#fff; font-size:1.6rem; font-weight:800; margin:0 0 4px; letter-spacing:-0.5px; }
                .flash-sale-title span { color:#ffd032; }
                .flash-sale-sub { color:rgba(255,255,255,0.65); font-size:13px; margin:0; }
                .flash-cd { display:flex; align-items:center; gap:6px; }
                .flash-cd-box { background:rgba(255,255,255,0.12); border:1px solid rgba(255,255,255,0.25); border-radius:8px; padding:6px 12px; text-align:center; min-width:54px; backdrop-filter:blur(6px); }
                .flash-cd-val { display:block; font-size:1.4rem; font-weight:800; color:#fff; line-height:1; }
                .flash-cd-lbl { display:block; font-size:9px; font-weight:600; color:rgba(255,255,255,0.6); letter-spacing:1px; margin-top:2px; }
                .flash-cd-sep { font-size:1.4rem; font-weight:800; color:#ffd032; margin-bottom:14px; }
                .flash-sale-badge { display:inline-flex; align-items:center; gap:6px; background:var(--primary-dark); color:#fff; font-size:11px; font-weight:700; padding:3px 10px; border-radius:20px; letter-spacing:0.5px; border:1px solid rgba(255,255,255,0.3); animation:flashPulse 1.4s ease-in-out infinite; }
                @keyframes flashPulse { 0%,100%{opacity:1} 50%{opacity:.7} }
                .flash-view-all, .flash-view-all:visited, .flash-view-all:active { color:#fff; font-size:13px; font-weight:600; text-decoration:none; border:1px solid rgba(255,255,255,0.45); padding:6px 16px; border-radius:20px; transition:all .2s; }
                .flash-view-all:hover { background:rgba(255,255,255,0.18); color:#fff; }
            </style>
            <div class="container">
                <div class="flash-sale-header">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="flash-sale-badge">⚡ LIVE NOW</span>
                        </div>
                        <h2 class="flash-sale-title">{{ $block['title'] ?: 'Flash Sale' }} — <span>{{ $block['flashSale']->name }}</span></h2>
                        <p class="flash-sale-sub">Hurry up! Offer ends in:</p>
                    </div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="flash-cd" id="flashCountdown" data-ends="{{ $block['flashSale']->ends_at->toISOString() }}">
                            <div class="flash-cd-box"><span class="flash-cd-val" id="fcd-d">00</span><span class="flash-cd-lbl">DAY</span></div>
                            <div class="flash-cd-sep">:</div>
                            <div class="flash-cd-box"><span class="flash-cd-val" id="fcd-h">00</span><span class="flash-cd-lbl">HRS</span></div>
                            <div class="flash-cd-sep">:</div>
                            <div class="flash-cd-box"><span class="flash-cd-val" id="fcd-m">00</span><span class="flash-cd-lbl">MIN</span></div>
                            <div class="flash-cd-sep">:</div>
                            <div class="flash-cd-box"><span class="flash-cd-val" id="fcd-s">00</span><span class="flash-cd-lbl">SEC</span></div>
                        </div>
                        <a href="{{ route('shop.flash-sale') }}" class="flash-view-all">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                </div>
                <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 g-3">
                    @foreach($block['flashSale']->products->take(10) as $product)
                        @include('frontend.components.product-card', ['product' => $product])
                    @endforeach
                </div>
            </div>
        </section>
        <script>
        (function(){
            var el = document.getElementById('flashCountdown');
            if (!el) return;
            var ends = new Date(el.dataset.ends).getTime();
            function tick(){
                var diff = ends - Date.now();
                if (diff <= 0) { el.closest('section').style.display='none'; return; }
                var d = Math.floor(diff/86400000);
                var h = Math.floor((diff%86400000)/3600000);
                var m = Math.floor((diff%3600000)/60000);
                var s = Math.floor((diff%60000)/1000);
                document.getElementById('fcd-d').textContent = String(d).padStart(2,'0');
                document.getElementById('fcd-h').textContent = String(h).padStart(2,'0');
                document.getElementById('fcd-m').textContent = String(m).padStart(2,'0');
                document.getElementById('fcd-s').textContent = String(s).padStart(2,'0');
            }
            tick(); setInterval(tick, 1000);
        })();
        </script>

    @elseif($block['type'] === 'category')
        <!-- Category Products (with category banner) -->
        <section class="section-block" style="padding-top:30px; padding-bottom:30px;">
            <div class="container">
                @if($block['category']->banner_url)
                    <a href="{{ route('shop.category', $block['category']->slug) }}" class="home-category-banner">
                        <picture>
                            @if($block['category']->mobile_banner_url)
                                <source media="(max-width: 767.98px)" srcset="{{ $block['category']->mobile_banner_url }}">
                            @endif
                            <img src="{{ $block['category']->banner_url }}" alt="{{ $block['category']->name }}" loading="lazy"
                                 width="1200" height="300"
                                 onerror="this.closest('.home-category-banner').style.display='none';">
                        </picture>
                    </a>
                @endif
                <div class="section-title-row">
                    <h2 class="section-title">{{ $block['title'] ?: $block['category']->name }}</h2>
                    <a href="{{ route('shop.category', $block['category']->slug) }}" class="section-view-all">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 g-3">
                    @foreach($block['products'] as $product)
                        @include('frontend.components.product-card', ['product' => $product])
                    @endforeach
                </div>
            </div>
        </section>

    @elseif($block['type'] === 'new_products')
        <!-- New Arrivals -->
        <section class="section-block">
            <div class="container">
                <div class="section-title-row">
                    <h2 class="section-title">🆕 @if($block['title']){{ $block['title'] }}@else New <span>Arrivals</span>@endif</h2>
                    <a href="{{ route('shop.products', ['sort'=>'newest']) }}" class="section-view-all">View More <i class="fas fa-arrow-right"></i></a>
                </div>
                <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 g-3">
                    @foreach($block['products'] as $product)
                        @include('frontend.components.product-card', ['product' => $product])
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endforeach

<!-- Home Page Content (from Site Content) -->
@if(!empty($homePageContent))
<section class="section-block" style="background:#fff; padding:48px 0;">
    <div class="container">
        <div class="home-page-content">{!! \App\Support\Seo::normalizeHeadings($homePageContent) !!}</div>
    </div>
</section>
@endif

<!-- Why Choose Us -->
<section class="section-block why-choose-us">
    <div class="container">
        <div class="text-center mb-5">
            <h2 style="font-size:26px; font-weight:800; color:#fff; letter-spacing:0.3px;">Why Shop with Us?</h2>
            <p style="color:rgba(255,255,255,0.7); font-size:14px; margin-top:6px;">We deliver the best experience every time</p>
        </div>
        <div class="row g-4">
            <div class="col-6 col-md-3 text-center">
                <div class="why-card">
                    <i class="fas fa-medal"></i>
                    <h3>Premium Quality</h3>
                    <p>Every product goes through strict quality control.</p>
                </div>
            </div>
            <div class="col-6 col-md-3 text-center">
                <div class="why-card">
                    <i class="fas fa-tags"></i>
                    <h3>Best Prices</h3>
                    <p>Direct sourcing means lowest prices for you.</p>
                </div>
            </div>
            <div class="col-6 col-md-3 text-center">
                <div class="why-card">
                    <i class="fas fa-truck-fast"></i>
                    <h3>Fast Delivery</h3>
                    <p>Inside Dhaka ৳70, Outside Dhaka ৳120 — nationwide coverage.</p>
                </div>
            </div>
            <div class="col-6 col-md-3 text-center">
                <div class="why-card">
                    <i class="fas fa-headset"></i>
                    <h3>Dedicated Support</h3>
                    <p>We are always here to help you, 7 days a week.</p>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- SEO content block (Admin -> Settings -> SEO). H1 is demoted to H2 so the
     homepage keeps a single H1. --}}
@if($seoHomeContent !== '')
    <section class="home-seo-content" aria-label="About OpenSesame BD">
        <div class="container">
            <div class="seo-rich-content">
                {!! $seoHomeContent !!}
            </div>
        </div>
    </section>
@endif

@endsection

@section('extra_js')
<script>
(function () {
    var hero = document.querySelector('.hero-swiper');
    if (!hero) return;

    var slides = Array.prototype.slice.call(hero.querySelectorAll('.swiper-slide'));
    if (!slides.length) return;

    slides.forEach(function (slide, index) {
        slide.classList.toggle('is-active', index === 0);
        slide.setAttribute('aria-hidden', index === 0 ? 'false' : 'true');
    });

    if (slides.length < 2) return;

    var current = 0;
    var timer = null;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var pagination = hero.querySelector('.swiper-pagination');
    var dots = [];

    if (pagination) {
        slides.forEach(function (_, index) {
            var dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'swiper-pagination-bullet' + (index === 0 ? ' active' : '');
            dot.setAttribute('aria-label', 'Slide ' + (index + 1));
            dot.addEventListener('click', function () {
                show(index);
                restart();
            });
            pagination.appendChild(dot);
            dots.push(dot);
        });
    }

    function show(index) {
        if (index === current) return;

        slides[current].classList.remove('is-active');
        slides[current].setAttribute('aria-hidden', 'true');
        if (dots[current]) dots[current].classList.remove('active');

        current = (index + slides.length) % slides.length;

        slides[current].classList.add('is-active');
        slides[current].setAttribute('aria-hidden', 'false');
        if (dots[current]) dots[current].classList.add('active');
    }

    function restart() {
        if (reduceMotion) return;
        clearInterval(timer);
        timer = setInterval(function () { show(current + 1); }, 4500);
    }

    var next = hero.querySelector('.swiper-button-next');
    var prev = hero.querySelector('.swiper-button-prev');

    if (next) next.addEventListener('click', function () { show(current + 1); restart(); });
    if (prev) prev.addEventListener('click', function () { show(current - 1); restart(); });

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) clearInterval(timer);
        else restart();
    });

    restart();
})();
</script>
@endsection
