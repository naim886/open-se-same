<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Product;
use Spatie\SchemaOrg\Schema;

/**
 * Builds the Product JSON-LD snippet from live product data.
 *
 * Used on the product detail page, product cards and all listing pages
 * (homepage, category, brand, search, offers, flash sale, related products)
 * so every product snippet exposes the same complete, valid schema.
 */
final class ProductSchema
{
    /**
     * Render a Product JSON-LD script once per product per request.
     */
    public static function render(Product $product): string
    {
        if (self::isRendered($product)) {
            return '';
        }

        self::markRendered($product);

        return self::build($product)->toScript();
    }

    public static function markRendered(Product $product): void
    {
        $request  = request();
        $rendered = (array) $request->attributes->get('product_schema_rendered', []);

        $rendered[$product->id] = true;
        $request->attributes->set('product_schema_rendered', $rendered);
    }

    public static function isRendered(Product $product): bool
    {
        $rendered = (array) request()->attributes->get('product_schema_rendered', []);

        return isset($rendered[$product->id]);
    }

    public static function build(Product $product): \Spatie\SchemaOrg\Product
    {
        $isVariant = $product->isVariantProduct();
        $range     = $isVariant ? $product->priceRange : null;

        if ($isVariant && $range) {
            $lowPrice  = round((float) $range['min'], 2);
            $highPrice = round((float) $range['max'], 2);
        } else {
            $lowPrice  = round((float) ($product->sale_price ?? $product->price ?? 0), 2);
            $highPrice = $lowPrice;
        }

        $url = trim((string) ($product->canonical_url ?? ''));

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            $url = route('shop.product', $product->slug);
        }

        $images = collect([$product->primary_photo])
            ->merge($product->relationLoaded('photos') ? $product->photos->pluck('photo_path') : [])
            ->filter()
            ->unique()
            ->values()
            ->map(static fn ($path) => asset('storage/' . $path))
            ->all();

        if ($images === []) {
            $images = [asset('images/og.webp')];
        }

        $description = html_entity_decode(
            strip_tags($product->short_description ?: ($product->meta_description ?: ($product->description ?? ''))),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $description = trim((string) preg_replace('/\s+/u', ' ', $description));

        $brandName = self::brandName($product);

        $sku = trim((string) ($product->sku ?? ''));

        if ($sku === '' && $isVariant && $product->relationLoaded('activeVariations')) {
            $sku = trim((string) $product->activeVariations->pluck('sku')->filter()->first());
        }

        $inStock = self::inStock($product, $isVariant);

        $availability = $inStock
            ? 'https://schema.org/InStock'
            : 'https://schema.org/OutOfStock';

        $seller = Schema::organization()
            ->name('OpenSesame BD')
            ->url(url('/'));

        if ($isVariant && $range && $highPrice > $lowPrice) {
            $offerCount = max(1, $product->relationLoaded('activeVariations') ? $product->activeVariations->count() : 1);

            $offer = Schema::aggregateOffer()
                ->lowPrice($lowPrice)
                ->highPrice($highPrice)
                ->offerCount($offerCount)
                ->priceCurrency('BDT')
                ->availability($availability)
                ->itemCondition('https://schema.org/NewCondition')
                ->url($url)
                ->priceValidUntil(now()->addYear()->format('Y-m-d'))
                ->seller($seller);
        } else {
            $offer = Schema::offer()
                ->price($lowPrice)
                ->priceCurrency('BDT')
                ->availability($availability)
                ->itemCondition('https://schema.org/NewCondition')
                ->url($url)
                ->priceValidUntil(now()->addYear()->format('Y-m-d'))
                ->seller($seller);
        }

        $schema = Schema::product()
            ->name($product->name)
            ->image($images)
            ->url($url)
            ->itemCondition('https://schema.org/NewCondition')
            ->offers($offer);

        if ($description !== '') {
            $schema->description($description);
        }

        if ($sku !== '') {
            $schema->sku($sku);
        }

        if ($product->category) {
            $schema->category($product->category->name);
        }

        $schema->brand(Schema::brand()->name($brandName));

        // AggregateRating / Review are intentionally omitted: the catalogue has no
        // genuine customer review data and invented ratings violate Google's policy.

        return $schema;
    }

    private static function brandName(Product $product): string
    {
        if ($product->relationLoaded('brand')) {
            return trim((string) ($product->brand?->name ?? '')) ?: 'OpenSesame BD';
        }

        $request = request();
        $brands  = $request->attributes->get('product_schema_brand_names');

        if (! is_array($brands)) {
            $brands = Brand::query()->pluck('name', 'id')->all();
            $request->attributes->set('product_schema_brand_names', $brands);
        }

        return trim((string) ($brands[$product->brand_id] ?? '')) ?: 'OpenSesame BD';
    }

    private static function inStock(Product $product, bool $isVariant): bool
    {
        if ($isVariant) {
            if ($product->relationLoaded('activeVariations')) {
                return $product->activeVariations->contains(
                    static fn ($variation) => (int) $variation->stock > 0
                );
            }

            return $product->stock === null || (int) $product->stock > 0;
        }

        return $product->stock === null || (int) $product->stock > 0;
    }
}
