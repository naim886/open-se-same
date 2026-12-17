{{-- SEO H1 (visually subtle, full semantic weight). When the editable SEO content
     provides its own H1, this heading becomes a plain block so the page keeps a
     single H1. --}}
@php $seoHeadingTag = !empty($contentHasH1) ? 'div' : 'h1'; @endphp
<div class="container" style="padding-top:20px; padding-bottom:4px;">
    <{{ $seoHeadingTag }} class="home-seo-h1">
        <span class="home-seo-h1-desktop">Unlock hidden treasures &amp; Premium miniature car &mdash; OpenSesame BD</span>
        <span class="home-seo-h1-mobile">Unlock hidden treasures &amp; Premium miniature car</span>
    </{{ $seoHeadingTag }}>
</div>

@include('frontend.partials.treasure-strip', ['block' => $treasureBlock ?? null])
