<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);
    }

    public function test_gallery_can_be_reordered_and_images_deleted_individually(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $photos = $this->photos($product, 3);   // sort_order 1, 2, 3

        // Drag order: 3rd, 1st, 2nd; delete the 2nd image in the same submit.
        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery_order' => ['photo:' . $photos[2]->id, 'photo:' . $photos[0]->id, 'photo:' . $photos[1]->id],
                'gallery_managed' => 1,
                'delete_photos' => [],
            ]))
            ->assertRedirect(route('product.index'));

        $this->assertSame(
            [$photos[2]->id => 1, $photos[0]->id => 2, $photos[1]->id => 3],
            $product->photos()->pluck('sort_order', 'id')->map(fn ($v) => (int) $v)->all()
        );

        // Now delete the middle image and keep the two survivors ordered.
        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery_order' => ['photo:' . $photos[2]->id, 'photo:' . $photos[0]->id],
                'gallery_managed' => 1,
                'delete_photos' => [$photos[1]->id],
            ]))
            ->assertRedirect(route('product.index'));

        $this->assertDatabaseMissing('product_photos', ['id' => $photos[1]->id]);
        $this->assertSame(
            [$photos[2]->id => 1, $photos[0]->id => 2],
            $product->photos()->pluck('sort_order', 'id')->map(fn ($v) => (int) $v)->all()
        );
    }

    public function test_new_uploads_are_appended_and_respect_the_preview_order(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $this->photos($product, 1);

        $files = [
            \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 40, 40),
            \Illuminate\Http\UploadedFile::fake()->image('b.jpg', 40, 40),
            \Illuminate\Http\UploadedFile::fake()->image('c.jpg', 40, 40),
        ];

        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery' => $files,
                'gallery_order' => ['new:2', 'new:0', 'new:1'],
                'gallery_managed' => 1,
            ]))
            ->assertRedirect(route('product.index'));

        $this->assertSame(4, $product->photos()->count());
        $this->assertSame([1, 2, 3, 4], $product->photos()->pluck('sort_order')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_new_upload_can_be_dragged_before_an_existing_image(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $existing = $this->photos($product, 1)[0];

        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery' => [\Illuminate\Http\UploadedFile::fake()->image('first.jpg', 40, 40)],
                'gallery_order' => ['new:0', 'photo:' . $existing->id],
                'gallery_managed' => 1,
            ]))
            ->assertRedirect(route('product.index'));

        $ordered = $product->photos()->get();

        $this->assertCount(2, $ordered);
        $this->assertNotSame($existing->id, $ordered[0]->id, 'The new upload should be first');
        $this->assertSame($existing->id, $ordered[1]->id);
        $this->assertSame([1, 2], $ordered->pluck('sort_order')->map(fn ($v) => (int) $v)->all());
    }

    public function test_removing_every_preview_skips_all_uploads(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg', 40, 40)],
                'gallery_order' => [],
                'gallery_managed' => 1,
            ]))
            ->assertRedirect(route('product.index'));

        $this->assertSame(0, $product->photos()->count());
    }

    public function test_storefront_thumbnails_follow_the_saved_order(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $photos = $this->photos($product, 3);

        $this->actingAs($admin)
            ->put(route('product.update', $product), $this->payload($product, [
                'gallery_order' => ['photo:' . $photos[1]->id, 'photo:' . $photos[2]->id, 'photo:' . $photos[0]->id],
                'gallery_managed' => 1,
            ]));

        $paths = $product->photos()->pluck('photo_path')->map(fn ($p) => basename($p))->all();

        $this->get(route('shop.product', $product->slug))
            ->assertOk()
            ->assertSeeInOrder($paths);
    }

    public function test_pos_search_payload_contains_sku(): void
    {
        $this->actingAs($this->admin());

        $product = $this->product(['sku' => 'PEN-BL437-07']);

        $response = $this->get(route('orders.create'))->assertOk();

        $response->assertSee('PEN-BL437-07');
        $response->assertSee('data-sku', false);
    }

    public function test_order_details_show_the_product_sku(): void
    {
        $admin = $this->admin();
        $product = $this->product(['sku' => 'PEN-NOIR-05']);

        $order = Order::query()->create([
            'order_number' => 'TEST-1001',
            'customer_name' => 'Test Customer',
            'customer_phone' => '01700000000',
            'customer_address' => 'Dhaka',
            'product_price' => 65,
            'delivery_charge' => 70,
            'total_amount' => 135,
            'order_date' => now(),
            'status' => 1,
        ]);

        $order->orderItems()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => 65,
            'subtotal' => 65,
        ]);

        $this->actingAs($admin)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('SKU')
            ->assertSee('PEN-NOIR-05');
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName('Super Admin'));

        return $user;
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::query()->create([
            'name' => 'Pens',
            'slug' => 'pens-'.uniqid(),
            'status' => 1,
        ]);

        return Product::query()->create(array_merge([
            'product_type' => 'simple',
            'category_id' => $category->id,
            'name' => 'Pentel EnerGel',
            'slug' => 'pentel-energel-'.uniqid(),
            'short_description' => 'Smooth gel pen',
            'price' => 100,
            'sale_price' => 65,
            'stock' => 10,
            'status' => 1,
            'sort_order' => 1,
        ], $attributes));
    }

    /**
     * @return array<int, ProductPhoto>
     */
    private function photos(Product $product, int $count): array
    {
        $photos = [];

        for ($i = 1; $i <= $count; $i++) {
            $photos[] = $product->photos()->create([
                'photo_path' => 'uploads/products/gallery/test-'.$i.'.webp',
                'sort_order' => $i,
                'status' => ProductPhoto::STATUS_ACTIVE,
            ]);
        }

        return $photos;
    }

    /**
     * Minimal valid payload for UpdateProductRequest.
     */
    private function payload(Product $product, array $extra = []): array
    {
        return array_merge([
            'product_type' => 'simple',
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'short_description' => $product->short_description,
            'price' => 100,
            'sale_price' => 65,
            'stock' => 10,
            'status' => 1,
            'sort_order' => 1,
        ], $extra);
    }
}
