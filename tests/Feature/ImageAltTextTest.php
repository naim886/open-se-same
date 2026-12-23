<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\ProductVariation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ImageAltTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);
    }

    public function test_admin_image_forms_include_alt_text_inputs(): void
    {
        $admin = $this->admin();
        $category = $this->category();
        $brand = $this->brand();
        $banner = Banner::query()->create([
            'title' => 'Banner', 'image' => 'uploads/banners/b.jpg', 'sort_order' => 1,
            'status' => Banner::STATUS_ACTIVE,
        ]);
        $blog = $this->blog();
        $page = $this->page();
        $product = $this->product($category);
        $product->photos()->create([
            'photo_path' => 'uploads/products/gallery/existing.webp',
            'alt_text' => 'Existing alt',
            'sort_order' => 1,
            'status' => ProductPhoto::STATUS_ACTIVE,
        ]);

        // Create forms.
        $this->actingAs($admin)->get(route('banner.create'))->assertOk()
            ->assertSee('name="image_alt"', false)
            ->assertSee('name="mobile_image_alt"', false);
        $this->actingAs($admin)->get(route('category.create'))->assertOk()
            ->assertSee('name="icon_alt"', false)
            ->assertSee('name="banner_alt"', false)
            ->assertSee('name="mobile_banner_alt"', false);
        $this->actingAs($admin)->get(route('brand.create'))->assertOk()
            ->assertSee('name="logo_alt"', false)
            ->assertSee('name="banner_alt"', false)
            ->assertSee('name="mobile_banner_alt"', false);
        $this->actingAs($admin)->get(route('blog.create'))->assertOk()
            ->assertSee('name="cover_photo_alt"', false);
        $this->actingAs($admin)->get(route('page.create'))->assertOk()
            ->assertSee('name="cover_photo_alt"', false);
        $this->actingAs($admin)->get(route('product.create'))->assertOk()
            ->assertSee('name="primary_photo_alt"', false)
            ->assertSee('name="og_image_alt"', false)
            ->assertSee('gallery_new_alts', false)
            ->assertSee('variants[${index}][image_alt]', false);

        // Edit forms.
        $this->actingAs($admin)->get(route('banner.edit', $banner))->assertOk()
            ->assertSee('name="image_alt"', false)->assertSee('name="mobile_image_alt"', false);
        $this->actingAs($admin)->get(route('category.edit', $category))->assertOk()
            ->assertSee('name="icon_alt"', false)->assertSee('name="banner_alt"', false)->assertSee('name="mobile_banner_alt"', false);
        $this->actingAs($admin)->get(route('brand.edit', $brand))->assertOk()
            ->assertSee('name="logo_alt"', false)->assertSee('name="banner_alt"', false)->assertSee('name="mobile_banner_alt"', false);
        $this->actingAs($admin)->get(route('blog.edit', $blog))->assertOk()
            ->assertSee('name="cover_photo_alt"', false);
        $this->actingAs($admin)->get(route('page.edit', $page))->assertOk()
            ->assertSee('name="cover_photo_alt"', false);
        $this->actingAs($admin)->get(route('product.edit', $product))->assertOk()
            ->assertSee('name="primary_photo_alt"', false)
            ->assertSee('name="og_image_alt"', false)
            ->assertSee('gallery_alts', false)
            ->assertSee('variants[${idx}][image_alt]', false);
    }

    public function test_banner_category_brand_blog_and_page_alt_text_is_saved_and_rendered(): void
    {
        $admin = $this->admin();

        // Banner
        $banner = Banner::query()->create([
            'title' => 'Home Banner', 'image' => 'uploads/banners/banner.webp',
            'mobile_image' => 'uploads/banners/banner-mobile.webp', 'sort_order' => 1,
            'status' => Banner::STATUS_ACTIVE,
        ]);
        $this->actingAs($admin)->put(route('banner.update', $banner), [
            'title' => 'Home Banner', 'image_alt' => 'Custom banner alt',
            'mobile_image_alt' => 'Custom mobile banner alt', 'sort_order' => 1,
            'status' => Banner::STATUS_ACTIVE,
        ])->assertRedirect(route('banner.index'));
        $this->assertSame('Custom banner alt', $banner->fresh()->image_alt);
        $this->assertSame('Custom mobile banner alt', $banner->fresh()->mobile_image_alt);
        $this->get('/')->assertOk()->assertSee('alt="Custom banner alt"', false);

        // Category
        $category = $this->category([
            'icon' => 'uploads/category/icon/icon.webp',
            'banner' => 'uploads/category/banner/banner.webp',
            'mobile_banner' => 'uploads/category/banner/mobile.webp',
        ]);
        $this->actingAs($admin)->put(route('category.update', $category), [
            'name' => $category->name, 'slug' => $category->slug,
            'short_description' => $category->short_description, 'status' => '1', 'sort_order' => 1,
            'icon_alt' => 'Custom category icon alt',
            'banner_alt' => 'Custom category banner alt',
            'mobile_banner_alt' => 'Custom category mobile alt',
        ])->assertRedirect(route('category.index'));
        $this->assertSame('Custom category icon alt', $category->fresh()->icon_alt);
        $this->get(route('shop.category', $category->slug))->assertOk()
            ->assertSee('alt="Custom category banner alt"', false);
        $this->get('/')->assertOk()->assertSee('alt="Custom category icon alt"', false);

        // Brand
        $brand = $this->brand([
            'logo' => 'uploads/brand/logo/logo.webp',
            'banner' => 'uploads/brand/banner/banner.webp',
            'mobile_banner' => 'uploads/brand/banner/mobile.webp',
        ]);
        $this->actingAs($admin)->put(route('brand.update', $brand), [
            'name' => $brand->name, 'slug' => $brand->slug,
            'short_description' => $brand->short_description, 'status' => '1', 'sort_order' => 1,
            'logo_alt' => 'Custom brand logo alt',
            'banner_alt' => 'Custom brand banner alt',
            'mobile_banner_alt' => 'Custom brand mobile alt',
        ])->assertRedirect(route('brand.index'));
        $this->assertSame('Custom brand logo alt', $brand->fresh()->logo_alt);
        $this->get(route('shop.brand', $brand->slug))->assertOk()
            ->assertSee('alt="Custom brand logo alt"', false)
            ->assertSee('alt="Custom brand banner alt"', false);

        // Blog
        $blog = $this->blog(['cover_photo' => 'uploads/blogs/cover.webp']);
        $this->actingAs($admin)->put(route('blog.update', $blog), [
            'title' => $blog->title, 'slug' => $blog->slug, 'status' => Blog::STATUS_ACTIVE,
            'meta_description' => $blog->meta_description, 'description' => $blog->description,
            'read_time' => 2, 'cover_photo_alt' => 'Custom blog cover alt',
        ])->assertRedirect(route('blog.index'));
        $this->assertSame('Custom blog cover alt', $blog->fresh()->cover_photo_alt);
        $this->get(route('shop.blogs'))->assertOk()->assertSee('alt="Custom blog cover alt"', false);
        $this->get(route('shop.blog', $blog->slug))->assertOk()->assertSee('alt="Custom blog cover alt"', false);

        // Page
        $page = $this->page(['cover_photo' => 'uploads/pages/cover.webp']);
        $this->actingAs($admin)->put(route('page.update', $page), [
            'title' => $page->title, 'slug' => $page->slug, 'status' => Page::STATUS_ACTIVE,
            'sort_order' => 1, 'meta_description' => $page->meta_description,
            'description' => $page->description, 'cover_photo_alt' => 'Custom page cover alt',
        ])->assertRedirect(route('page.index'));
        $this->assertSame('Custom page cover alt', $page->fresh()->cover_photo_alt);
        $this->get(route('shop.page', $page->slug))->assertOk()->assertSee('alt="Custom page cover alt"', false);
    }

    public function test_product_primary_gallery_variation_and_og_image_alt_text_is_saved_and_rendered(): void
    {
        $admin = $this->admin();
        $category = $this->category();

        $product = $this->product($category, [
            'primary_photo' => 'uploads/products/primary/main.webp',
            'og_image' => 'uploads/products/og/og.webp',
            'primary_photo_alt' => 'Old primary alt',
            'og_image_alt' => 'Old og alt',
        ]);

        $photo = $product->photos()->create([
            'photo_path' => 'uploads/products/gallery/gallery.webp',
            'alt_text' => 'Old gallery alt',
            'sort_order' => 1,
            'status' => ProductPhoto::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)->put(route('product.update', $product), [
            'product_type' => Product::PRODUCT_TYPE_SIMPLE,
            'category_id' => $category->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'short_description' => $product->short_description,
            'price' => 100,
            'sale_price' => null,
            'stock' => 5,
            'status' => 1,
            'sort_order' => 1,
            'primary_photo_alt' => 'Custom primary alt',
            'og_image_alt' => 'Custom OG alt',
            'gallery_managed' => 1,
            'gallery_order' => ['photo:' . $photo->id],
            'gallery_alts' => [$photo->id => 'Custom gallery alt'],
        ])->assertRedirect(route('product.index'));

        $product->refresh();
        $this->assertSame('Custom primary alt', $product->primary_photo_alt);
        $this->assertSame('Custom OG alt', $product->og_image_alt);
        $this->assertSame('Custom gallery alt', $photo->fresh()->alt_text);

        $this->get(route('shop.product', $product->slug))->assertOk()
            ->assertSee('alt="Custom primary alt"', false)
            ->assertSee('alt="Custom gallery alt"', false)
            ->assertSee('<meta property="og:image:alt" content="Custom OG alt">', false);

        // Variation image alt text is stored when updating an existing variation.
        $variantProduct = $this->product($category, [
            'product_type' => Product::PRODUCT_TYPE_VARIANT,
            'price' => 100,
            'stock' => 5,
        ]);
        $variation = $variantProduct->variations()->create([
            'sku' => 'VAR-ALT-1',
            'price' => 120,
            'stock' => 2,
            'status' => 1,
            'image' => 'uploads/products/variations/variant.webp',
            'image_alt' => 'Old variation alt',
        ]);

        $this->actingAs($admin)->put(route('product.update', $variantProduct), [
            'product_type' => Product::PRODUCT_TYPE_VARIANT,
            'category_id' => $category->id,
            'name' => $variantProduct->name,
            'slug' => $variantProduct->slug,
            'short_description' => $variantProduct->short_description,
            'status' => 1,
            'sort_order' => 1,
            'variants' => [[
                'id' => $variation->id,
                'attribute_name_ids' => [1],
                'attribute_value_ids' => [1],
                'sku' => 'VAR-ALT-1',
                'price' => 120,
                'stock' => 2,
                'image_alt' => 'Custom variation alt',
            ]],
        ])->assertRedirect(route('product.index'));

        $this->assertSame('Custom variation alt', $variation->fresh()->image_alt);
        $this->assertSame('Custom variation alt', $variation->fresh()->toFrontendArray()['image_alt']);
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
            'name' => 'Category ' . Str::random(5),
            'slug' => 'category-' . strtolower(Str::random(8)),
            'short_description' => 'Short category description',
            'status' => Category::STATUS_ACTIVE,
            'sort_order' => 1,
        ], $attributes));
    }

    private function brand(array $attributes = []): Brand
    {
        return Brand::query()->create(array_merge([
            'name' => 'Brand ' . Str::random(5),
            'slug' => 'brand-' . strtolower(Str::random(8)),
            'short_description' => 'Short brand description',
            'status' => Brand::STATUS_ACTIVE,
            'sort_order' => 1,
        ], $attributes));
    }

    private function blog(array $attributes = []): Blog
    {
        return Blog::query()->create(array_merge([
            'title' => 'Blog ' . Str::random(5),
            'slug' => 'blog-' . strtolower(Str::random(8)),
            'meta_title' => 'Blog title',
            'meta_description' => 'Blog description',
            'description' => '<p>Blog body</p>',
            'author' => 'Author',
            'read_time' => 2,
            'status' => Blog::STATUS_ACTIVE,
        ], $attributes));
    }

    private function page(array $attributes = []): Page
    {
        return Page::query()->create(array_merge([
            'title' => 'Page ' . Str::random(5),
            'slug' => 'page-' . strtolower(Str::random(8)),
            'meta_title' => 'Page title',
            'meta_description' => 'Page description',
            'description' => '<p>Page body</p>',
            'status' => Page::STATUS_ACTIVE,
            'sort_order' => 1,
        ], $attributes));
    }

    private function product(Category $category, array $attributes = []): Product
    {
        return Product::query()->create(array_merge([
            'product_type' => Product::PRODUCT_TYPE_SIMPLE,
            'category_id' => $category->id,
            'name' => 'Product ' . Str::random(5),
            'slug' => 'product-' . strtolower(Str::random(8)),
            'short_description' => 'Short product description',
            'price' => 100,
            'sale_price' => null,
            'stock' => 5,
            'status' => Product::STATUS_ACTIVE,
            'sort_order' => 1,
        ], $attributes));
    }
}
