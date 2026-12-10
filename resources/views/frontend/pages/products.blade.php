@extends('frontend.layouts.app')

@php
    $seoTitle = $category
        ? \App\Support\Seo::title($category->meta_title, $category->name . ' â€“ Buy Online in Bangladesh | OpenSesame BD')
        : 'All Products â€“ OpenSesame BD';

    $seoDescription = $category
        ? \App\Support\Seo::description(
            $category->meta_description,
            $category->short_description,
            'Shop ' . $category->name . ' at OpenSesame BD with fast delivery across Bangladesh.'
        )
        : \App\Support\Seo::description(null, null, 'Shop all products at OpenSesame BD with fast delivery across Bangladesh.');

    $seoCanonical = $category?->canonical_url;
    $seoOgImage   = $category?->banner_url ?? asset('images/og.webp');
@endphp

@section('title', $seoTitle)
@section('meta_description', $seoDescription)
@section('og_title', $seoTitle)
@section('og_description', $seoDescription)
@section('og_image', $seoOgImage)
@section('canonical', (string) $seoCanonical)
@section('robots', 'index, follow')

@section('schema')
@php
use Spatie\SchemaOrg\Schema;
use Illuminate\Support\Str;
$schemaPageTitle = $category ? $category->name.' - OpenSesame BD' : 'All Products - OpenSesame BD';
$schemaPageDesc  = $category
    ? 'Shop '.$category->name.' at OpenSesame BD. Best quality products with fast delivery across Bangladesh.'
    : 'Shop all products at OpenSesame BD. treasures s, miniature car & fashion with fast delivery across Bangladesh.';
$schemaPageUrl   = $category ? route('shop.category', $category->slug) : route('shop.products');
echo Schema::collectionPage()
    ->name($schemaPageTitle)
    ->description($schemaPageDesc)
    ->url($schemaPageUrl)
    ->toScript();
$schemaBreadItems = [Schema::listItem()->position(1)->name('Home')->item(route('shop.home'))];
if ($category) {
    $schemaBreadItems[] = Schema::listItem()->position(2)->name($category->name)->item(route('shop.category', $category->slug));
} else {
    $schemaBreadItems[] = Schema::listItem()->position(2)->name('All Products')->item(route('shop.products'));
}
echo Schema::breadcrumbList()->itemListElement($schemaBreadItems)->toScript();
if ($products->count() > 0) {
    $schemaListItems = $products->take(20)->values()->map(fn($p, $i) =>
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
    echo Schema::itemList()->name($schemaPageTitle)->itemListElement($schemaListItems)->toScript();
}
@endphp
@endsection

@section('content')
    @include('frontend.partials.product-listing')
@endsection

@section('extra_js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof ocTrackGA4 === 'function') {
        ocTrackGA4('view_item_list', {
            item_list_name: {!! json_encode($gaListName) !!},
            items: {!! json_encode($gaListItems) !!}
        });
    }

    @if(request('q'))
    // â”€â”€ Meta Pixel + GA4: Search â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    if (typeof ocTrack === 'function') {
        ocTrack('Search', {
            search_string: {!! json_encode(request('q')) !!}
        }, {!! json_encode($searchEventId ?? '') !!});
    }
    @endif
});
</script>
@endsection

