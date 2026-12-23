<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductIndexLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_index_uses_combined_columns_and_mobile_scroll_bar(): void
    {
        $admin = $this->admin();
        $category = Category::query()->create([
            'name' => 'Pens',
            'slug' => 'pens-index',
            'short_description' => 'Writing instruments',
            'status' => Category::STATUS_ACTIVE,
            'sort_order' => 1,
        ]);
        $brand = Brand::query()->create([
            'name' => 'Pentel',
            'slug' => 'pentel-index',
            'short_description' => 'Japanese stationery brand',
            'status' => Brand::STATUS_ACTIVE,
            'sort_order' => 1,
        ]);
        Product::query()->create([
            'product_type' => Product::PRODUCT_TYPE_SIMPLE,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Pentel EnerGel',
            'slug' => 'pentel-energel-index',
            'short_description' => 'Smooth gel pen',
            'price' => 120,
            'stock' => 5,
            'status' => Product::STATUS_ACTIVE,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('product.index'))
            ->assertOk()
            ->assertSee('Category / Brand')
            ->assertSee('Type / Status')
            ->assertSee('Created / Updated')
            ->assertSee('productTableScrollTop', false)
            ->assertSee('productTableScroll', false)
            ->assertSee('min-width: 1050px', false)
            ->assertDontSee('<th>Category</th>', false)
            ->assertDontSee('<th>Brand</th>', false)
            ->assertDontSee('<th>Type</th>', false)
            ->assertDontSee('<th>Status</th>', false)
            ->assertDontSee('<th>Created At</th>', false);
    }

    public function test_storefront_desktop_nav_has_blog_and_footer_excludes_cart_checkout_admin_logout(): void
    {
        $this->get('/')->assertOk();
        $html = (string) $this->get('/')->getContent();

        $this->assertMatchesRegularExpression('/<nav class="category-nav">.*?<\/nav>/s', $html, 'Desktop category navigation is missing');
        preg_match('/<nav class="category-nav">.*?<\/nav>/s', $html, $navMatch);
        $this->assertStringContainsString(route('shop.blogs'), $navMatch[0]);
        $this->assertStringContainsString('Blog', preg_replace('/\s+/', ' ', $navMatch[0]));

        $this->assertMatchesRegularExpression('/<footer class="main-footer">.*?<\/footer>/s', $html, 'Storefront footer is missing');
        preg_match('/<footer class="main-footer">.*?<\/footer>/s', $html, $footerMatch);
        $footer = $footerMatch[0];

        $this->assertStringNotContainsString('Shopping Cart', $footer);
        $this->assertStringNotContainsString('>Checkout', $footer);
        $this->assertStringNotContainsString('Admin Panel', $footer);
        $this->assertStringNotContainsString('Logout', $footer);
        $this->assertStringNotContainsString('footer-link-button', $footer);
    }

    public function test_image_upload_fields_show_recommended_dimensions(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('product.create'))->assertOk()
            ->assertSee('OG Image (1200px X 630px)')
            ->assertSee('Product Primary Photo (800px X 800px recommended)')
            ->assertSee('Product Gallery (Multiple Images - 800px X 800px recommended)')
            ->assertSee('Variation Image');

        $this->actingAs($admin)->get(route('blog.create'))->assertOk()
            ->assertSee('Cover Photo (1200px X 630px recommended)');

        $this->actingAs($admin)->get(route('page.create'))->assertOk()
            ->assertSee('Cover Photo (1200px X 630px recommended)');

        $this->actingAs($admin)->get(route('banner.create'))->assertOk()
            ->assertSee('Banner Image (1920px X 520px recommended)')
            ->assertSee('Mobile Banner Image (770x430px recommended)');

        $this->actingAs($admin)->get(route('category.create'))->assertOk()
            ->assertSee('Category icon (128px X 128px)')
            ->assertSee('Category banner (1920px X 480px)');

        $this->actingAs($admin)->get(route('brand.create'))->assertOk()
            ->assertSee('Brand logo (400px X 400px)')
            ->assertSee('Brand banner (1920px X 480px)');
    }

    private function admin(): User
    {
        Role::findOrCreate('Super Admin');

        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }
}
