<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\FlashSale;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoryDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);
    }

    public function test_parent_category_discount_applies_to_child_category_products(): void
    {
        $parent  = $this->category(['name' => 'Parent', 'discount_percent' => 10]);
        $child   = $this->category(['name' => 'Child', 'category_id' => $parent->id]);
        $product = $this->product($child, ['price' => 100]);

        Product::applyStorePricing([$product]);

        $this->assertSame(90.0, (float) $product->sale_price);
    }

    public function test_child_category_discount_overrides_the_parent(): void
    {
        $parent  = $this->category(['name' => 'Parent', 'discount_percent' => 10]);
        $child   = $this->category(['name' => 'Child', 'category_id' => $parent->id, 'discount_percent' => 25]);
        $product = $this->product($child, ['price' => 100]);

        Product::applyStorePricing([$product]);

        $this->assertSame(75.0, (float) $product->sale_price);
    }

    public function test_category_discount_is_shown_on_the_storefront(): void
    {
        $parent  = $this->category(['name' => 'Discount Parent', 'discount_percent' => 10]);
        $child   = $this->category(['name' => 'Discount Child', 'category_id' => $parent->id]);
        $product = $this->product($child, ['name' => 'Discounted Pen', 'price' => 100, 'slug' => 'discounted-pen']);

        $this->get(route('shop.category', $child->slug))
            ->assertOk()
            ->assertSee('Discounted Pen')
            ->assertSee('৳90');
    }

    public function test_flash_sale_percentage_category_discount_covers_child_categories(): void
    {
        $parent  = $this->category(['name' => 'Flash Parent']);
        $child   = $this->category(['name' => 'Flash Child', 'category_id' => $parent->id]);

        $sale = $this->flashSale(['discount_type' => 'percent']);
        $sale->categories()->attach($parent->id, ['discount_amount' => 20]);

        $product = $this->product($child, ['price' => 150]);

        Product::applyStorePricing([$product]);

        $this->assertSame(120.0, (float) $product->sale_price);
    }

    public function test_flash_sale_fixed_category_discount(): void
    {
        $category = $this->category(['name' => 'Fixed Cat']);

        $sale = $this->flashSale(['discount_type' => 'fixed']);
        $sale->categories()->attach($category->id, ['discount_amount' => 40]);

        $product = $this->product($category, ['price' => 150]);

        Product::applyStorePricing([$product]);

        $this->assertSame(110.0, (float) $product->sale_price);
    }

    public function test_admin_can_save_multiple_category_discounts(): void
    {
        $c1 = $this->category(['name' => 'Cat One']);
        $c2 = $this->category(['name' => 'Cat Two']);

        $this->actingAs($this->admin())
            ->post(route('flash-sale.store'), [
                'name'                => 'Multi Category Sale',
                'discount_type'       => 'percent',
                'starts_at'           => now()->subHour()->format('Y-m-d\TH:i'),
                'ends_at'             => now()->addDay()->format('Y-m-d\TH:i'),
                'status'              => 1,
                'category_ids'        => [$c1->id, $c2->id],
                'category_discounts'  => [10, 35],
            ])
            ->assertRedirect(route('flash-sale.index'));

        $sale = FlashSale::query()->where('name', 'Multi Category Sale')->firstOrFail();

        $this->assertSame('percent', $sale->discount_type);
        $this->assertSame(
            [$c1->id => 10.0, $c2->id => 35.0],
            $sale->categories->mapWithKeys(fn ($category) => [
                (int) $category->id => (float) $category->pivot->discount_amount,
            ])->all()
        );
    }

    public function test_public_flash_sale_page_lists_discounted_products(): void
    {
        $category = $this->category(['name' => 'Sale Cat']);
        $product  = $this->product($category, ['name' => 'Flash Item', 'price' => 200, 'slug' => 'flash-item']);

        $sale = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 25]);

        $this->get(route('shop.flash-sale'))
            ->assertOk()
            ->assertSee('Flash Item')
            ->assertSee('৳150')
            ->assertSee('Flash Sale Test');
    }

    public function test_product_page_and_related_products_show_campaign_discount(): void
    {
        $category = $this->category(['name' => 'Related Discount Cat']);
        $product  = $this->product($category, [
            'name' => 'Main Discounted Item',
            'price' => 100,
            'slug' => 'main-discounted-item',
        ]);

        $this->product($category, [
            'name' => 'Related Discounted Item',
            'price' => 200,
            'slug' => 'related-discounted-item',
        ]);

        $sale = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 10]);

        $this->get(route('shop.product', $product->slug))
            ->assertOk()
            ->assertSee('Main Discounted Item')
            ->assertSee('10% Savings')
            ->assertSee('Related Discounted Item')
            ->assertSee('৳180'); // related product discounted price
    }

    public function test_variant_product_discount_reaches_variations_and_price_range(): void
    {
        $category = $this->category(['name' => 'Variant Discount Cat']);
        $product  = $this->product($category, [
            'name'         => 'Variant Discounted Item',
            'price'        => 200,
            'slug'         => 'variant-discounted-item',
            'product_type' => Product::PRODUCT_TYPE_VARIANT,
        ]);

        foreach ([200, 250] as $index => $price) {
            \App\Models\ProductVariation::query()->create([
                'product_id' => $product->id,
                'price'      => $price,
                'stock'      => 5,
                'status'     => 1,
                'sort_order' => $index + 1,
            ]);
        }

        $sale = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 20]);

        $product->load('activeVariations');

        Product::applyStorePricing([$product]);

        $this->assertSame(
            [160.0, 200.0],
            $product->activeVariations
                ->pluck('sale_price')
                ->map(static fn ($price) => (float) $price)
                ->all()
        );

        $this->assertSame(
            ['min' => 160.0, 'max' => 200.0],
            $product->priceRange
        );

        $this->get(route('shop.product', $product->slug))
            ->assertOk()
            ->assertSee('20% Savings');
    }

    public function test_flash_sale_page_lists_biggest_discounts_first(): void
    {
        $bigCategory   = $this->category(['name' => 'Big Discount Cat']);
        $smallCategory = $this->category(['name' => 'Small Discount Cat']);

        $this->product($bigCategory, [
            'name' => 'Huge Deal Widget',
            'price' => 100,
            'slug' => 'huge-deal-widget',
        ]);

        $this->product($smallCategory, [
            'name' => 'Tiny Deal Widget',
            'price' => 100,
            'slug' => 'tiny-deal-widget',
        ]);

        $sale = $this->flashSale();
        $sale->categories()->attach($bigCategory->id, ['discount_amount' => 30]);
        $sale->categories()->attach($smallCategory->id, ['discount_amount' => 5]);

        $html = $this->get(route('shop.flash-sale'))->assertOk()->getContent();

        $this->assertLessThan(
            strpos($html, 'Tiny Deal Widget'),
            strpos($html, 'Huge Deal Widget'),
            'The biggest discount should be listed first.'
        );
    }

    public function test_homepage_flash_sale_view_all_links_to_the_flash_sale_page(): void
    {
        $category = $this->category(['name' => 'Home Sale Cat']);
        $this->product($category, ['name' => 'Home Flash Item', 'price' => 100]);

        $sale = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 10]);

        HomepageSection::query()->create([
            'type'       => HomepageSection::TYPE_FLASH_SALE,
            'title'      => 'Flash',
            'status'     => HomepageSection::STATUS_ACTIVE,
            'sort_order' => 1,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee(route('shop.flash-sale'), false)
            ->assertSee('Home Flash Item');
    }

    public function test_admin_flash_sale_forms_render_category_discounts(): void
    {
        $admin    = $this->admin();
        $category = $this->category(['name' => 'Form Category']);
        $sale     = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 15]);

        $this->actingAs($admin)
            ->get(route('flash-sale.create'))
            ->assertOk()
            ->assertSee('Category Discounts')
            ->assertSee('Percentage (%)');

        $this->actingAs($admin)
            ->get(route('flash-sale.edit', $sale))
            ->assertOk()
            ->assertSee('Category Discounts')
            ->assertSee('Form Category');
    }

    public function test_admin_can_save_a_category_discount(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('category.create'))
            ->assertOk()
            ->assertSee('Category discount (%)');

        $this->actingAs($admin)
            ->post(route('category.store'), [
                'name'              => 'Discounted Category',
                'slug'              => 'discounted-category',
                'short_description' => 'Short',
                'status'            => (string) Category::STATUS_ACTIVE,
                'sort_order'        => 1,
                'discount_percent'  => 12.5,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('category.index'));

        $this->assertSame(
            12.5,
            (float) Category::query()->where('slug', 'discounted-category')->value('discount_percent')
        );

        $this->actingAs($admin)
            ->get(route('category.edit', Category::query()->where('slug', 'discounted-category')->firstOrFail()))
            ->assertOk()
            ->assertSee('Category discount (%)')
            ->assertSee('12.5');
    }

    public function test_admin_order_create_page_uses_campaign_prices(): void
    {
        $admin    = $this->admin();
        $category = $this->category(['name' => 'POS Discount Cat']);

        $this->product($category, [
            'name' => 'POS Discounted Item',
            'price' => 100,
            'slug' => 'pos-discounted-item',
        ]);

        $sale = $this->flashSale();
        $sale->categories()->attach($category->id, ['discount_amount' => 15]);

        $this->actingAs($admin)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertSee('POS Discounted Item')
            ->assertSee('"price":85', false);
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
            'slug'              => 'cat-' . Str::random(8),
            'short_description' => 'Short',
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
            'slug'              => 'prod-' . Str::random(8),
            'short_description' => 'Short',
            'price'             => 100,
            'stock'             => 10,
            'status'            => Product::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }

    private function flashSale(array $attributes = []): FlashSale
    {
        return FlashSale::query()->create(array_merge([
            'name'          => 'Flash Sale Test',
            'discount_type' => 'percent',
            'starts_at'     => now()->subHour(),
            'ends_at'       => now()->addDay(),
            'status'        => FlashSale::STATUS_ACTIVE,
        ], $attributes));
    }
}
