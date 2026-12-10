<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        Setting::set('seo.home.meta_title', 'Custom home SEO title');
        Setting::set('seo.home.meta_description', 'Custom home SEO description.');
        Setting::set('seo.home.canonical', '');
    }

    public function test_homepage_uses_the_configured_seo_metadata(): void
    {
        Setting::set('seo.home.content', '<h2>Homepage SEO block</h2><p>Useful content with a <a href="/products">link</a>.</p>');

        $response = $this->get('/')->assertOk();

        $response->assertSee('<title>Custom home SEO title</title>', false);
        $response->assertSee('content="Custom home SEO description."', false);
        $response->assertSee('<link rel="canonical" href="' . rtrim(url('/'), '/') . '/"', false);
        $response->assertSee('Homepage SEO block', false);
        $response->assertSee('href="/products"', false);
    }

    public function test_homepage_keeps_exactly_one_h1_when_seo_content_contains_one(): void
    {
        Setting::set('seo.home.content', '<h1>Sneaky H1</h1><p>Body</p>');

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count(strtolower($html), '<h1'), 'The homepage must keep a single H1');
        $this->assertStringContainsString('<h2>Sneaky H1</h2>', $html);
    }

    public function test_homepage_canonical_override_is_used(): void
    {
        Setting::set('seo.home.canonical', 'https://open-se-same-v2.test/landing-home');

        $this->get('/')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://open-se-same-v2.test/landing-home"', false)
            ->assertSee('<meta property="og:url" content="https://open-se-same-v2.test/landing-home"', false);
    }

    public function test_category_page_uses_its_own_seo_fields_and_content(): void
    {
        $category = $this->category([
            'name'             => 'Desk Toys',
            'slug'             => 'desk-toys',
            'meta_title'       => 'Desk Toys – Custom Category Title',
            'meta_description' => 'Custom category meta description for search engines.',
            'description'      => '<h2>About desk toys</h2><p>Long category copy.</p>',
        ]);

        $response = $this->get(route('shop.category', $category->slug))->assertOk();

        $response->assertSee('<title>Desk Toys – Custom Category Title</title>', false);
        $response->assertSee('content="Custom category meta description for search engines."', false);
        $response->assertSee('<link rel="canonical" href="' . route('shop.category', $category->slug) . '"', false);
        $response->assertSee('<h2>About desk toys</h2>', false);
        $response->assertSee('Long category copy.', false);
    }

    public function test_brand_page_uses_its_own_seo_fields(): void
    {
        $brand = $this->brand([
            'name'             => 'Pentel',
            'slug'             => 'pentel-seo',
            'meta_title'       => 'Pentel Pens – Custom Brand Title',
            'meta_description' => 'Custom brand meta description.',
            'description'      => '<h2>Why Pentel</h2><p>Brand copy.</p>',
        ]);

        $this->get(route('shop.brand', $brand->slug))
            ->assertOk()
            ->assertSee('<title>Pentel Pens – Custom Brand Title</title>', false)
            ->assertSee('content="Custom brand meta description."', false)
            ->assertSee('<h2>Why Pentel</h2>', false);
    }

    public function test_canonical_drops_tracking_and_filter_parameters_but_keeps_pagination(): void
    {
        $category = $this->category(['name' => 'Pens', 'slug' => 'pens-seo']);

        $this->get(route('shop.category', $category->slug) . '?utm_source=fb&gclid=123&sort=price_asc&page=2')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="' . route('shop.category', $category->slug) . '?page=2"', false);
    }

    public function test_product_page_exposes_valid_product_structured_data(): void
    {
        $category = $this->category();
        $brand = $this->brand();
        $product = $this->product($category, $brand, [
            'name'        => 'Pentel SEO Product',
            'slug'        => 'pentel-seo-product',
            'sku'         => 'SEO-SKU-1',
            'price'       => 120,
            'sale_price'  => 99,
            'stock'       => 5,
        ]);

        $html = $this->get(route('shop.product', $product->slug))->assertOk()->getContent();

        $schema = null;
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            if (($decoded['@type'] ?? null) === 'Product') {
                $schema = $decoded;
                break;
            }
        }

        $this->assertNotNull($schema, 'Product JSON-LD was not found');
        $this->assertSame('Pentel SEO Product', $schema['name']);
        $this->assertSame('SEO-SKU-1', $schema['sku']);
        $this->assertSame('https://schema.org/NewCondition', $schema['itemCondition']);
        $this->assertSame('https://schema.org/InStock', $schema['offers']['availability']);
        $this->assertSame(99.0, (float) $schema['offers']['price']);
        $this->assertSame('BDT', $schema['offers']['priceCurrency']);
        $this->assertSame('Brand SEO', $schema['brand']['name'] ?? null);
        $this->assertArrayNotHasKey('aggregateRating', $schema, 'Ratings must not be invented');
        $this->assertArrayNotHasKey('review', $schema, 'Reviews must not be invented');
    }

    public function test_product_canonical_override_is_printed(): void
    {
        $category = $this->category();
        $product = $this->product($category, null, [
            'slug'          => 'canonical-product',
            'canonical_url' => 'https://open-se-same-v2.test/preferred-product',
        ]);

        $this->get(route('shop.product', $product->slug))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://open-se-same-v2.test/preferred-product"', false);
    }

    public function test_cart_and_search_are_noindex(): void
    {
        $this->get(route('shop.cart'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex', false);

        $this->get(route('shop.search', ['q' => 'pen']))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_admin_can_save_category_and_product_seo_fields(): void
    {
        $admin = $this->admin();
        $category = $this->category(['name' => 'Pens', 'slug' => 'pens-admin']);

        $this->actingAs($admin)
            ->put(route('category.update', $category->id), [
                'name'              => 'Pens',
                'slug'              => 'pens-admin',
                'short_description' => 'Short',
                'status'            => (string) Category::STATUS_ACTIVE,
                'sort_order'        => 1,
                'meta_title'        => 'Admin saved title',
                'meta_description'  => 'Admin saved description',
                'canonical_url'     => 'https://open-se-same-v2.test/pens-canonical',
                'description'       => '<h2>Saved content</h2>',
            ])
            ->assertRedirect(route('category.index'));

        $category->refresh();
        $this->assertSame('Admin saved title', $category->meta_title);
        $this->assertSame('Admin saved description', $category->meta_description);
        $this->assertSame('https://open-se-same-v2.test/pens-canonical', $category->canonical_url);
        $this->assertSame('<h2>Saved content</h2>', $category->description);

        $product = $this->product($category, null, ['slug' => 'admin-product']);

        $this->actingAs($admin)
            ->put(route('product.update', $product->id), [
                'product_type'      => 'simple',
                'category_id'       => $category->id,
                'name'              => $product->name,
                'slug'              => $product->slug,
                'short_description' => $product->short_description,
                'price'             => 100,
                'sale_price'        => 90,
                'stock'             => 10,
                'status'            => 1,
                'sort_order'        => 1,
                'meta_title'        => 'Product admin title',
                'meta_description'  => 'Product admin description',
                'canonical_url'     => 'https://open-se-same-v2.test/product-canonical',
            ])
            ->assertRedirect(route('product.index'));

        $product->refresh();
        $this->assertSame('Product admin title', $product->meta_title);
        $this->assertSame('Product admin description', $product->meta_description);
        $this->assertSame('https://open-se-same-v2.test/product-canonical', $product->canonical_url);
    }

    public function test_settings_seo_tab_saves_only_seo_keys(): void
    {
        Setting::set('delivery.inside_dhaka', '70');

        $this->actingAs($this->admin())
            ->put(route('settings.update'), [
                'section' => 'seo',
                'settings' => [
                    'seo.home.meta_title'       => 'Settings title',
                    'seo.home.meta_description' => 'Settings description',
                    'seo.home.canonical'        => 'https://open-se-same-v2.test/home',
                    'seo.home.content'          => '<h2>Settings content</h2>',
                ],
            ])
            ->assertRedirect();

        $this->assertSame('Settings title', Setting::get('seo.home.meta_title'));
        $this->assertSame('<h2>Settings content</h2>', Setting::get('seo.home.content'));
        $this->assertSame('70', Setting::get('delivery.inside_dhaka'), 'Other sections must be untouched');
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('Super Admin'));

        return $user;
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
            'name'              => 'Brand SEO',
            'slug'              => 'brand-' . Str::random(8),
            'short_description' => 'Brand short description',
            'status'            => Brand::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }

    private function product(Category $category, ?Brand $brand = null, array $attributes = []): Product
    {
        return Product::query()->create(array_merge([
            'product_type'      => 'simple',
            'category_id'       => $category->id,
            'brand_id'          => $brand?->id,
            'name'              => 'SEO Product',
            'slug'              => 'seo-product-' . Str::random(8),
            'short_description' => 'Product short description',
            'price'             => 100,
            'sale_price'        => 90,
            'stock'             => 5,
            'status'            => 1,
            'sort_order'        => 1,
        ], $attributes));
    }
}
