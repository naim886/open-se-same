@extends('frontend.layouts.app')

@php
    $seoTitle = $flashSale
        ? $flashSale->name . ' – Flash Sale | OpenSesame BD'
        : 'Flash Sale – OpenSesame BD';

    $seoDescription = $flashSale
        ? 'Shop the ' . $flashSale->name . ' at OpenSesame BD. Limited-time discounts with fast delivery across Bangladesh.'
        : 'Limited-time flash sale offers at OpenSesame BD.';
@endphp

@section('title', $seoTitle)
@section('meta_description', $seoDescription)
@section('og_title', $seoTitle)
@section('og_description', $seoDescription)
@section('canonical', '')
@section('robots', 'index, follow')

@section('content')
<section class="section-block flash-sale-page" style="background: var(--hero-gradient); padding-top:36px; padding-bottom:36px;">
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
        .flash-page-empty { text-align:center; padding:56px 20px; background:#fff; border-radius:14px; }
        .flash-page-empty i { font-size:44px; color:var(--primary); margin-bottom:12px; display:block; }
        .flash-page-empty h2 { font-weight:700; color:var(--text-dark); }

        /* Pagination + result summary sit on the gradient: keep them legible. */
        .flash-sale-page .app-pagination-summary p,
        .flash-sale-page .app-pagination-summary .text-muted { color:rgba(255,255,255,0.8) !important; font-size:13px; }
        .flash-sale-page .app-pagination-summary .fw-semibold { color:#fff; }
        .flash-sale-page .app-pagination { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; }
        .flash-sale-page .pagination { gap:4px; }
        .flash-sale-page .pagination .page-link {
            color:#fff;
            background:rgba(255,255,255,0.12);
            border:1px solid rgba(255,255,255,0.35);
            border-radius:8px;
            min-width:36px;
            text-align:center;
        }
        .flash-sale-page .pagination .page-link:hover {
            background:rgba(255,255,255,0.28);
            border-color:rgba(255,255,255,0.6);
            color:#fff;
        }
        .flash-sale-page .pagination .page-item.active .page-link {
            background:#fff;
            border-color:#fff;
            color:var(--primary-dark);
            font-weight:700;
        }
        .flash-sale-page .pagination .page-item.disabled .page-link {
            background:rgba(255,255,255,0.06);
            border-color:rgba(255,255,255,0.18);
            color:rgba(255,255,255,0.4);
        }
        @media (max-width: 767.98px) {
            .flash-sale-header { gap:14px; }
            .flash-sale-title { font-size:1.35rem; }
        }
    </style>

    <div class="container">
        <div class="flash-sale-header">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="flash-sale-badge"><i class="fas fa-bolt"></i> LIVE NOW</span>
                </div>
                <h1 class="flash-sale-title">
                    Flash Sale
                    @if($flashSale)
                        <span>— {{ $flashSale->name }}</span>
                    @endif
                </h1>
                <p class="flash-sale-sub">
                    {{ $flashSale ? 'Hurry up! Offer ends in:' : 'There is no flash sale running right now.' }}
                </p>
            </div>

            <div class="d-flex align-items-center gap-3 flex-wrap">
                @if($flashSale)
                    <div class="flash-cd" id="flashPageCountdown" data-ends="{{ $flashSale->ends_at->toISOString() }}">
                        <div class="flash-cd-box"><span class="flash-cd-val" data-cd="d">00</span><span class="flash-cd-lbl">DAY</span></div>
                        <div class="flash-cd-sep">:</div>
                        <div class="flash-cd-box"><span class="flash-cd-val" data-cd="h">00</span><span class="flash-cd-lbl">HRS</span></div>
                        <div class="flash-cd-sep">:</div>
                        <div class="flash-cd-box"><span class="flash-cd-val" data-cd="m">00</span><span class="flash-cd-lbl">MIN</span></div>
                        <div class="flash-cd-sep">:</div>
                        <div class="flash-cd-box"><span class="flash-cd-val" data-cd="s">00</span><span class="flash-cd-lbl">SEC</span></div>
                    </div>
                @endif
                <a href="{{ route('shop.products') }}" class="flash-view-all">Browse All <i class="fas fa-arrow-right"></i></a>
            </div>
        </div>

        @if($flashSale && $products->count() > 0)
            <div class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-5 g-3">
                @foreach($products as $product)
                    @include('frontend.components.product-card', ['product' => $product])
                @endforeach
            </div>

            <div class="d-flex justify-content-center mt-4">
                {{ $products->links() }}
            </div>
        @else
            <div class="flash-page-empty">
                <i class="fas fa-bolt"></i>
                <h2 class="h5">No flash sale running right now</h2>
                <p class="text-muted mb-3">Check back soon — new offers go live regularly.</p>
                <a href="{{ route('shop.products') }}" class="btn"
                   style="background:var(--primary-gradient);color:#fff;padding:10px 24px;border-radius:6px;">
                    Browse all products
                </a>
            </div>
        @endif
    </div>
</section>
@endsection

@section('extra_js')
<script>
(function () {
    var el = document.getElementById('flashPageCountdown');
    if (!el) return;

    var ends = new Date(el.dataset.ends).getTime();

    function set(unit, value) {
        var node = el.querySelector('[data-cd="' + unit + '"]');
        if (node) node.textContent = String(value).padStart(2, '0');
    }

    function tick() {
        var diff = ends - Date.now();

        if (diff <= 0) {
            el.querySelectorAll('[data-cd]').forEach(function (n) { n.textContent = '00'; });
            return;
        }

        set('d', Math.floor(diff / 86400000));
        set('h', Math.floor((diff % 86400000) / 3600000));
        set('m', Math.floor((diff % 3600000) / 60000));
        set('s', Math.floor((diff % 60000) / 1000));
    }

    tick();
    setInterval(tick, 1000);
})();
</script>
@endsection
