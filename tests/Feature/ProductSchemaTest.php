<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_listing_includes_complete_product_schema_for_every_product_card(): void
    {
        $category = $this->category(['name' => 'Pentel', 'slug' => 'pentel-schema']);
        $brand    = $this->brand(['name' => 'Pentel', 'slug' => 'pentel-brand-schema']);

        $inStock = $this->product($category, $brand, [
            'name'              => 'Pentel EnerGel Pen',
            'slug'              => 'pentel-energel-pen',
            'sku'               => 'PNT-ENERGEL-01',
            'short_description' => 'Smooth quick-drying gel pen.',
            'primary_photo'     => 'uploads/products/primary/energel.webp',
            'price'             => 250,
            'sale_price'        => 199,
            'stock'             => 8,
        ]);

        $outOfStock = $this->product($category, $brand, [
            'name'              => 'Pentel GraphGear Pencil',
            'slug'              => 'pentel-graphgear-pencil',
            'sku'               => 'PNT-GRAPHGEAR-02',
            'short_description' => 'Professional drafting pencil.',
            'primary_photo'     => 'uploads/products/primary/graphgear.webp',
            'price'             => 450,
            'sale_price'        => null,
            'stock'             => 0,
        ]);

        $html = $this->get(route('shop.category', $category->slug))->assertOk()->getContent();

        $schemas = $this->productSchemas($html);
        $this->assertNotEmpty($schemas, 'Category listing must output Product JSON-LD');

        $byName = collect($schemas)->keyBy('name');

        $this->assertTrue($byName->has($inStock->name), 'In-stock product schema missing from category listing');
        $this->assertTrue($byName->has($outOfStock->name), 'Out-of-stock product schema missing from category listing');

        $schema = $byName->get($inStock->name);

        $this->assertSame($inStock->short_description, $schema['description']);
        $this->assertSame('Product', $schema['@type']);
        $this->assertSame('PNT-ENERGEL-01', $schema['sku']);
        $this->assertSame('Pentel', $schema['brand']['name']);
        $this->assertSame(route('shop.product', $inStock->slug), $schema['url']);
        $this->assertContains(asset('storage/uploads/products/primary/energel.webp'), (array) $schema['image']);
        $this->assertSame('Pentel', $schema['category']);
        $this->assertSame('https://schema.org/NewCondition', $schema['itemCondition']);
        $this->assertSame(199.0, (float) $schema['offers']['price']);
        $this->assertSame('BDT', $schema['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $schema['offers']['availability']);
        $this->assertSame('https://schema.org/NewCondition', $schema['offers']['itemCondition']);
        $this->assertSame('OpenSesame BD', $schema['offers']['seller']['name']);
        $this->assertArrayNotHasKey('aggregateRating', $schema, 'Ratings must not be invented');
        $this->assertArrayNotHasKey('review', $schema, 'Reviews must not be invented');

        $outSchema = $byName->get($outOfStock->name);
        $this->assertSame(450.0, (float) $outSchema['offers']['price']);
        $this->assertSame('https://schema.org/OutOfStock', $outSchema['offers']['availability']);
        $this->assertSame('BDT', $outSchema['offers']['priceCurrency']);
    }

    public function test_brand_and_search_listings_include_complete_product_schema(): void
    {
        $category = $this->category(['name' => 'Writing', 'slug' => 'writing-schema']);
        $brand    = $this->brand(['name' => 'Faber-Castell', 'slug' => 'faber-castell-schema']);
        $product  = $this->product($category, $brand, [
            'name'              => 'Faber-Castell Sketch Pen',
            'slug'              => 'faber-castell-sketch-pen',
            'sku'               => 'FC-SKETCH-05',
            'short_description' => 'Sketch pen set for artists.',
            'price'             => 320,
            'sale_price'        => 300,
            'stock'             => 4,
        ]);

        foreach ([
            route('shop.brand', $brand->slug),
            route('shop.products', ['q' => 'Sketch Pen']),
            route('shop.products'),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $schemas = $this->productSchemas($html);

            $match = collect($schemas)->firstWhere('name', $product->name);

            $this->assertNotNull($match, "Product schema missing on {$url}");
            $this->assertSame('Faber-Castell', $match['brand']['name']);
            $this->assertSame('FC-SKETCH-05', $match['sku']);
            $this->assertSame('https://schema.org/InStock', $match['offers']['availability']);
            $this->assertSame('https://schema.org/NewCondition', $match['offers']['itemCondition']);
            $this->assertSame('BDT', $match['offers']['priceCurrency']);
            $this->assertSame(300.0, (float) $match['offers']['price']);
        }
    }

    public function test_homepage_product_snippets_include_availability_and_full_schema_without_duplicates(): void
    {
        $category = $this->category(['name' => 'Pens', 'slug' => 'pens-home-schema']);
        $brand    = $this->brand(['name' => 'Pilot', 'slug' => 'pilot-home-schema']);

        $product = $this->product($category, $brand, [
            'name'              => 'Pilot Juice Gel Pen',
            'slug'              => 'pilot-juice-gel-pen',
            'sku'               => 'PLT-JUICE-03',
            'short_description' => 'Smooth gel pen for everyday writing.',
            'primary_photo'     => 'uploads/products/primary/juice.webp',
            'price'             => 180,
            'sale_price'        => 150,
            'stock'             => 12,
        ]);

        HomepageSection::query()->create([
            'type'       => HomepageSection::TYPE_NEW_PRODUCTS,
            'title'      => 'New Arrivals',
            'status'     => HomepageSection::STATUS_ACTIVE,
            'sort_order' => 1,
        ]);

        $html = $this->get(route('shop.home'))->assertOk()->getContent();
        $schemas = $this->productSchemas($html);

        $matching = collect($schemas)->where('name', $product->name)->values();

        $this->assertCount(1, $matching, 'Homepage must output one Product schema per product');
        $schema = $matching->first();

        $this->assertSame('Pilot', $schema['brand']['name']);
        $this->assertSame('PLT-JUICE-03', $schema['sku']);
        $this->assertSame($product->short_description, $schema['description']);
        $this->assertSame(route('shop.product', $product->slug), $schema['url']);
        $this->assertNotEmpty($schema['image']);
        $this->assertSame('https://schema.org/NewCondition', $schema['itemCondition']);
        $this->assertSame(150.0, (float) $schema['offers']['price']);
        $this->assertSame('BDT', $schema['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $schema['offers']['availability']);
        $this->assertSame('OpenSesame BD', $schema['offers']['seller']['name']);
        $this->assertArrayNotHasKey('aggregateRating', $schema);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /**
     * Collect every Product JSON-LD object from the page, including products
     * nested inside ItemList nodes.
     *
     * @return array<int, array<string, mixed>>
     */
    private function productSchemas(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        $products = [];

        $collect = function ($node) use (&$collect, &$products): void {
            if (! is_array($node)) {
                return;
            }

            if (isset($node['@type']) && $node['@type'] === 'Product') {
                $products[] = $node;
            }

            foreach ($node as $value) {
                if (is_array($value)) {
                    $collect($value);
                }
            }
        };

        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded, 'Invalid JSON-LD: ' . $json);
            $collect($decoded);
        }

        return $products;
    }

    private function category(array $attributes = []): Category
    {
        return Category::query()->create(array_merge([
            'name'              => 'Category ' . Str::random(5),
            'slug'              => 'category-' . Str::random(8),
            'short_description' => 'Short category description',
            'status'            => Category::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }

    private function brand(array $attributes = []): Brand
    {
        return Brand::query()->create(array_merge([
            'name'              => 'Brand ' . Str::random(5),
            'slug'              => 'brand-' . Str::random(8),
            'short_description' => 'Short brand description',
            'status'            => Brand::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }

    private function product(Category $category, ?Brand $brand, array $attributes = []): Product
    {
        return Product::query()->create(array_merge([
            'product_type'      => 'simple',
            'category_id'       => $category->id,
            'brand_id'          => $brand?->id,
            'name'              => 'Product ' . Str::random(5),
            'slug'              => 'product-' . Str::random(8),
            'short_description' => 'Short product description',
            'price'             => 100,
            'sale_price'        => null,
            'stock'             => 5,
            'status'            => Product::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }
}
