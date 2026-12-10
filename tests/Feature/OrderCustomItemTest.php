<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderCustomItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);
    }

    public function test_a_custom_item_can_be_added_to_an_order(): void
    {
        $this->actingAs($this->admin())
            ->post(route('orders.store'), $this->payload([
                'product_ids'   => ['custom'],
                'custom_names'  => ['Gift wrapping (large)'],
                'quantities'    => [2],
                'unit_prices'   => [150],
            ]))
            ->assertRedirect(route('orders.index'));

        $order = Order::query()->latest('id')->firstOrFail();
        $item  = $order->orderItems()->firstOrFail();

        $this->assertNull($item->product_id);
        $this->assertSame('Gift wrapping (large)', $item->product_name);
        $this->assertSame(2, (int) $item->quantity);
        $this->assertSame(300.0, (float) $item->subtotal);
        $this->assertSame('Gift wrapping (large)', $item->display_name);
    }

    public function test_a_custom_item_without_a_name_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('orders.store'), $this->payload([
                'product_ids'  => ['custom'],
                'custom_names' => [''],
                'quantities'   => [1],
                'unit_prices'  => [100],
            ]))
            ->assertSessionHas('error');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_unit_price_can_be_changed_while_editing_an_order(): void
    {
        $admin   = $this->admin();
        $product = $this->product();

        $this->actingAs($admin)->post(route('orders.store'), $this->payload([
            'product_ids' => [$product->id],
            'quantities'  => [2],
            'unit_prices' => [100],
            'order_total' => 300,
        ]));

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(200.0, (float) $order->orderItems()->first()->subtotal);

        // Re-price the line to 175.50 each.
        $this->actingAs($admin)
            ->put(route('orders.update', $order), $this->payload([
                'product_ids' => [$product->id],
                'quantities'  => [2],
                'unit_prices' => [175.50],
                'order_total' => 421,
            ]))
            ->assertRedirect(route('orders.index'));

        $item = $order->fresh()->orderItems()->firstOrFail();
        $this->assertSame(175.50, (float) $item->unit_price);
        $this->assertSame(351.0, (float) $item->subtotal);
        $this->assertSame(421.0, (float) $order->fresh()->total_amount);
    }

    public function test_editing_an_order_keeps_the_product_name_snapshot(): void
    {
        $admin   = $this->admin();
        $product = $this->product(['name' => 'Pentel EnerGel Noir']);

        $this->actingAs($admin)->post(route('orders.store'), $this->payload([
            'product_ids' => [$product->id],
            'quantities'  => [1],
            'unit_prices' => [65],
        ]));

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame('Pentel EnerGel Noir', $order->orderItems()->first()->product_name);

        $this->actingAs($admin)
            ->put(route('orders.update', $order), $this->payload([
                'product_ids' => [$product->id],
                'quantities'  => [1],
                'unit_prices' => [70],
            ]))
            ->assertRedirect(route('orders.index'));

        $item = $order->fresh()->orderItems()->firstOrFail();
        $this->assertSame('Pentel EnerGel Noir', $item->product_name);
        $this->assertSame(70.0, (float) $item->unit_price);
    }

    public function test_invoice_and_label_print_item_names_instead_of_ids(): void
    {
        $admin   = $this->admin();
        $product = $this->product(['name' => 'Pentel EnerGel Noir']);

        $this->actingAs($admin)->post(route('orders.store'), $this->payload([
            'product_ids'  => [$product->id, 'custom'],
            'custom_names' => ['', 'Handwritten note'],
            'quantities'   => [1, 1],
            'unit_prices'  => [65, 20],
        ]));

        $order = Order::query()->latest('id')->with('orderItems.product')->firstOrFail();

        $html = view('backend.modules.order.pdf.invoice', [
            'order' => $order,
            'company' => [
                'name' => 'OpenSesame BD', 'address' => 'Dhaka', 'phone' => '017', 'email' => 'a@b.c',
                'bin' => '', 'mushak' => '', 'website' => '', 'vat_note' => '', 'footer' => '', 'terms' => '',
            ],
        ])->render();

        $this->assertStringContainsString('Pentel EnerGel Noir', $html);
        $this->assertStringContainsString('Handwritten note', $html);
        $this->assertStringNotContainsString('Product #' . $product->id, $html);

        $this->actingAs($admin)
            ->get(route('orders.invoice', $order))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_legacy_order_items_without_a_snapshot_fall_back_to_the_product_name(): void
    {
        $product = $this->product(['name' => 'Legacy Product Name']);

        $order = Order::query()->create([
            'order_number'     => 'LEGACY-1',
            'customer_name'    => 'Old Customer',
            'customer_phone'   => '01700000000',
            'customer_address' => 'Dhaka',
            'product_price'    => 50,
            'delivery_charge'  => 70,
            'total_amount'     => 120,
            'order_date'       => now(),
            'status'           => 1,
        ]);

        $item = $order->orderItems()->create([
            'product_id'   => $product->id,
            'product_name' => null,
            'quantity'     => 1,
            'unit_price'   => 50,
            'subtotal'     => 50,
        ]);

        $this->assertSame('Legacy Product Name', $item->display_name);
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
            'name'   => 'Pens',
            'slug'   => 'pens-' . uniqid(),
            'status' => 1,
        ]);

        return Product::query()->create(array_merge([
            'product_type'      => 'simple',
            'category_id'       => $category->id,
            'name'              => 'Pentel EnerGel',
            'slug'              => 'pentel-energel-' . uniqid(),
            'short_description' => 'Smooth gel pen',
            'price'             => 100,
            'sale_price'        => 65,
            'stock'             => 10,
            'status'            => 1,
            'sort_order'        => 1,
        ], $attributes));
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'product_ids'       => [],
            'quantities'        => [],
            'unit_prices'       => [],
            'variation_ids'     => [],
            'variation_labels'  => [],
            'product_price'     => 100,
            'delivery_location' => 1,
            'delivery_charge'   => 70,
            'paid_amount'       => 0,
            'order_total'       => 170,
            'customer_name'     => 'Test Customer',
            'customer_phone'    => '01700000000',
            'customer_address'  => 'Dhaka, Bangladesh',
            'status'            => 1,
            'source'            => 'admin',
        ], $extra);
    }
}
