<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SiteContent;
use App\Support\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class HeadingSemanticsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, string> tag names (h1..h6) in DOM order
     */
    private function headingTags(TestResponse $response): array
    {
        $html = (string) $response->getContent();

        if (preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $bodyMatch)) {
            $html = $bodyMatch[1];
        }

        $html = (string) preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1>#is', '', $html);

        preg_match_all('#<h([1-6])\b#i', $html, $matches);

        return array_map(static fn ($level) => 'h' . $level, $matches[1]);
    }

    public function test_homepage_starts_with_h1_and_has_no_chrome_headings(): void
    {
        $response = $this->get('/')->assertOk();

        $headings = $this->headingTags($response);

        $this->assertNotEmpty($headings);
        $this->assertSame('h1', $headings[0], 'The homepage must start with its H1, not a Menu/UI heading');

        $html = (string) $response->getContent();
        $this->assertStringNotContainsString('<h5 class="offcanvas-title"', $html);
        $this->assertStringNotContainsString('<h4 class="footer-heading">', $html);
        $this->assertStringNotContainsString('>Added to cart!</h5>', $html);
    }

    public function test_category_listing_search_and_quick_order_have_semantic_headings(): void
    {
        $category = $this->category(['name' => 'Kewpie', 'slug' => 'kewpie-headings']);
        $product  = $this->product($category, [
            'name' => 'Kewpie Sandwich Spread',
            'slug' => 'kewpie-sandwich-spread-headings',
        ]);

        $categoryHeadings = $this->headingTags($this->get(route('shop.category', $category->slug))->assertOk());
        $this->assertSame(['h1'], $categoryHeadings);

        $categoryHtml = (string) $this->get(route('shop.category', $category->slug))->getContent();
        $this->assertStringContainsString('<h1 class="shop-page-title">Kewpie</h1>', $categoryHtml);

        $productsHeadings = $this->headingTags($this->get(route('shop.products'))->assertOk());
        $this->assertSame(['h1'], $productsHeadings);

        $searchHeadings = $this->headingTags($this->get(route('shop.search', ['q' => 'kewpie']))->assertOk());
        $this->assertSame(['h1'], $searchHeadings);

        $this->get(route('shop.products'))
            ->assertOk()
            ->assertSee('<h1 class="m-0 fw-bold"', false)
            ->assertSee('All Products</h1>', false);

        $quickOrder = $this->get(route('shop.quick-order', $product->slug))->assertOk();
        $this->assertSame(['h1', 'h2'], $this->headingTags($quickOrder));

        $quickOrderHtml = (string) $quickOrder->getContent();
        $this->assertStringContainsString('<h1 class="fw-bold mb-2" style="font-size:15px; line-height:1.2;">Kewpie Sandwich Spread</h1>', $quickOrderHtml);
        $this->assertStringContainsString('<h2 class="checkout-card-title">', $quickOrderHtml);
        $this->assertStringContainsString('Quick Order</h2>', $quickOrderHtml);
    }

    public function test_product_page_normalises_site_content_and_description_headings(): void
    {
        $category = $this->category();

        $product = $this->product($category, [
            'name'        => 'Headings Product',
            'slug'        => 'headings-product',
            'description' => '<h1>Big heading</h1><p>Copy</p><h4>Nested heading</h4>',
        ]);

        SiteContent::query()->updateOrCreate(
            ['key' => 'delivery_policy'],
            [
                'label' => 'Delivery Info',
                'value' => '<h6 class="fw-bold mb-3">Delivery Charges</h6><p>Inside Dhaka</p>',
                'type'  => SiteContent::TYPE_HTML,
            ]
        );

        SiteContent::query()->updateOrCreate(
            ['key' => 'return_policy'],
            [
                'label' => 'Return Policy',
                'value' => '<h6 class="fw-bold mb-3">Return Conditions</h6><p>3 days</p>',
                'type'  => SiteContent::TYPE_HTML,
            ]
        );

        $response = $this->get(route('shop.product', $product->slug))->assertOk();
        $html     = (string) $response->getContent();

        $this->assertSame(1, substr_count(strtolower($html), '<h1'), 'Exactly one H1 on the product page');

        // Description H1 -> H2 (visual H1 kept via the h1 class), H4 -> H3.
        $this->assertStringContainsString('<h2 class="h1">Big heading</h2>', $html);
        $this->assertStringContainsString('<h3 class="h4">Nested heading</h3>', $html);

        // Admin/CMS H6 headings become H2 sections while keeping their visual size.
        $this->assertStringContainsString('<h2 class="h6 fw-bold mb-3">Delivery Charges</h2>', $html);
        $this->assertStringContainsString('<h2 class="h6 fw-bold mb-3">Return Conditions</h2>', $html);

        $headings = $this->headingTags($response);
        $this->assertSame('h1', $headings[0]);
        $this->assertStringNotContainsString('h6', implode(',', $headings));
        $this->assertStringNotContainsString('h4', implode(',', $headings));
        $this->assertStringNotContainsString('h5', implode(',', $headings));
    }

    public function test_seo_normalize_headings_helper(): void
    {
        $this->assertSame(
            '<h2 class="h6">A</h2><h2 class="h6">B</h2>',
            Seo::normalizeHeadings('<h6>A</h6><h6>B</h6>', 2)
        );

        $this->assertSame(
            '<h2>Top</h2><h3 class="h4">Child</h3><h2>Next</h2>',
            Seo::normalizeHeadings('<h2>Top</h2><h4>Child</h4><h2>Next</h2>', 2)
        );

        $this->assertSame(
            '<h2 class="h1 fw-bold" style="color:red;">Title</h2>',
            Seo::normalizeHeadings('<h1 class="fw-bold" style="color:red;">Title</h1>', 2)
        );

        $this->assertSame('<p>No headings</p>', Seo::normalizeHeadings('<p>No headings</p>', 2));
    }

    public function test_auth_pages_have_an_h1(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<h1 class="auth-title">Welcome Back!</h1>', false);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('<h1 class="auth-title">Create Your Account</h1>', false);
    }

    // ── helpers ──────────────────────────────────────────────────────────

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

    private function product(Category $category, array $attributes = []): Product
    {
        return Product::query()->create(array_merge([
            'product_type'      => 'simple',
            'category_id'       => $category->id,
            'name'              => 'Product ' . Str::random(5),
            'slug'              => 'product-' . Str::random(8),
            'short_description' => 'Short product description',
            'price'             => 100,
            'stock'             => 5,
            'status'            => Product::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }
}
