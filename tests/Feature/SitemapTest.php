<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_generation_includes_all_dynamic_pages_and_uses_the_given_domain(): void
    {
        $category = $this->category(['name' => 'Sitemap Category', 'slug' => 'sitemap-category']);
        $brand    = $this->brand(['name' => 'Sitemap Brand', 'slug' => 'sitemap-brand']);
        $product  = $this->product($category, ['name' => 'Sitemap Product', 'slug' => 'sitemap-product']);
        $blog     = $this->blog(['title' => 'Sitemap Blog Post', 'slug' => 'sitemap-blog-post']);
        $page     = Page::query()->create([
            'title'            => 'Sitemap Landing Page',
            'slug'             => 'sitemap-landing-page',
            'meta_title'       => 'Sitemap Landing Page',
            'meta_description' => 'Landing page for sitemap test.',
            'description'      => '<p>Content</p>',
            'status'           => Page::STATUS_ACTIVE,
            'sort_order'       => 1,
        ]);

        $path = storage_path('framework/testing-sitemap.xml');

        try {
            $this->artisan('sitemap:generate', [
                '--url'  => 'https://opensesame.com.bd',
                '--path' => $path,
            ])->assertSuccessful();

            $this->assertFileExists($path);
            $xml = (string) file_get_contents($path);

            // Domain is never the local .test domain, every URL uses the live https domain.
            $this->assertStringNotContainsString('.test', $xml);
            preg_match_all('#<loc>(.*?)</loc>#', $xml, $matches);
            $urls = $matches[1];
            $this->assertNotEmpty($urls);

            foreach ($urls as $url) {
                $this->assertStringStartsWith('https://opensesame.com.bd', html_entity_decode($url));
            }

            $decoded = array_map('html_entity_decode', $urls);

            $expected = [
                'https://opensesame.com.bd',
                'https://opensesame.com.bd/products',
                'https://opensesame.com.bd/offer',
                'https://opensesame.com.bd/flash-sale',
                'https://opensesame.com.bd/blogs',
                'https://opensesame.com.bd/contact-us-element',
                'https://opensesame.com.bd/track-order',
                'https://opensesame.com.bd/category/' . $category->slug,
                'https://opensesame.com.bd/brand/' . $brand->slug,
                'https://opensesame.com.bd/product/' . $product->slug,
                'https://opensesame.com.bd/blog/' . $blog->slug,
                'https://opensesame.com.bd/' . $page->slug,
            ];

            foreach ($expected as $url) {
                $this->assertContains($url, $decoded, "Sitemap is missing {$url}");
            }

            $summary = Cache::get('sitemap:last_generated');
            $this->assertSame('https://opensesame.com.bd', $summary['base_url'] ?? null);
            $this->assertSame(count($urls), $summary['url_count'] ?? null);
            $this->assertSame(1, $summary['counts']['products'] ?? null);
            $this->assertSame(1, $summary['counts']['brands'] ?? null);
            $this->assertSame(1, $summary['counts']['blogs'] ?? null);
            $this->assertSame(1, $summary['counts']['pages'] ?? null);
        } finally {
            @unlink($path);
        }
    }

    public function test_tracking_page_shows_regenerate_button_and_live_request_domain_not_test_domain(): void
    {
        $this->category(['name' => 'Button Category', 'slug' => 'button-category']);
        $this->brand(['name' => 'Button Brand', 'slug' => 'button-brand']);
        $this->product($this->category(['name' => 'P2', 'slug' => 'cat-p2']), ['name' => 'Button Product', 'slug' => 'button-product']);
        $this->blog(['title' => 'Button Blog', 'slug' => 'button-blog']);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('https://opensesame.com.bd/admin/tracking')
            ->assertOk()
            ->assertSee('Regenerate Sitemap')
            ->assertSee('sitemap-regenerate-form', false)
            ->assertSee('https://opensesame.com.bd/admin/tracking/sitemap', false)
            ->assertSee('https://opensesame.com.bd/sitemap.xml', false)
            ->assertDontSee('open-se-same-v2.test', false);

        $originalFile = public_path('sitemap.xml');
        $original     = is_file($originalFile) ? file_get_contents($originalFile) : null;

        try {
            $this->actingAs($admin)
                ->post('https://opensesame.com.bd/admin/tracking/sitemap')
                ->assertRedirect()
                ->assertSessionHas('success');

            $this->assertFileExists($originalFile);
            $xml = (string) file_get_contents($originalFile);

            $this->assertStringContainsString('https://opensesame.com.bd/product/button-product', $xml);
            $this->assertStringContainsString('https://opensesame.com.bd/brand/button-brand', $xml);
            $this->assertStringContainsString('https://opensesame.com.bd/blog/button-blog', $xml);
            $this->assertStringContainsString('https://opensesame.com.bd/category/button-category', $xml);
            $this->assertStringNotContainsString('.test', $xml);
        } finally {
            if ($original === null) {
                @unlink($originalFile);
            } else {
                file_put_contents($originalFile, $original);
            }
        }
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function admin(): User
    {
        Role::findOrCreate('Super Admin');

        $user = User::factory()->create();
        $user->assignRole('Super Admin');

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
            'name'              => 'Brand ' . Str::random(5),
            'slug'              => 'brand-' . Str::random(8),
            'short_description' => 'Short brand description',
            'status'            => Brand::STATUS_ACTIVE,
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

    private function blog(array $attributes = []): Blog
    {
        return Blog::query()->create(array_merge([
            'title'            => 'Blog ' . Str::random(5),
            'slug'             => 'blog-' . Str::random(8),
            'meta_title'       => 'Blog Title',
            'meta_description' => 'Blog description',
            'description'      => '<p>Blog content</p>',
            'author'           => 'Author',
            'read_time'        => 2,
            'status'           => Blog::STATUS_ACTIVE,
        ], $attributes));
    }
}
