<?php

namespace Tests\Feature;

use App\Jobs\PushStockToExternalJob;
use App\Jobs\SyncAllStockJob;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockSyncLog;
use App\Models\User;
use App\Services\StockSync\ExternalStockClient;
use App\Services\StockSync\StockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        config([
            'stock_sync.enabled'   => false,
            'stock_sync.base_url'  => '',
            'stock_sync.api_key'   => '',
            'stock_sync.timeout'   => 15,
            'stock_sync.auto_push' => true,
            'stock_sync.auto_pull' => true,
        ]);
    }

    public function test_stock_sync_is_configured_from_env_config_not_database_settings(): void
    {
        $this->assertFalse((bool) config('stock_sync.enabled'));
        $this->assertSame('', config('stock_sync.base_url'));
        $this->assertSame('', config('stock_sync.api_key'));

        $this->enableStockSync();

        $this->assertTrue((bool) config('stock_sync.enabled'));
        $this->assertSame('https://stock.example.test', config('stock_sync.base_url'));
        $this->assertSame('secret-key', config('stock_sync.api_key'));
    }

    public function test_local_product_and_variation_stock_changes_queue_a_push_job(): void
    {
        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'LOCAL-SKU-1', 'stock' => 10]);

        $variation = ProductVariation::query()->create([
            'product_id' => $product->id,
            'sku'        => 'LOCAL-VAR-1',
            'price'      => 100,
            'stock'      => 4,
            'status'     => 1,
            'sort_order' => 1,
        ]);

        $this->enableStockSync();
        Queue::fake();

        $product->update(['stock' => 7]);
        $variation->update(['stock' => 2]);

        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'LOCAL-SKU-1' && $job->stock === 7);
        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'LOCAL-VAR-1' && $job->stock === 2);
    }

    public function test_order_stock_restore_and_decrement_queue_push_jobs(): void
    {
        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'ORDER-SKU-1', 'stock' => 10]);

        $variation = ProductVariation::query()->create([
            'product_id' => $product->id,
            'sku'        => 'ORDER-VAR-1',
            'price'      => 100,
            'stock'      => 5,
            'status'     => 1,
            'sort_order' => 1,
        ]);

        $order = Order::query()->create([
            'order_number'     => 'ORD-' . Str::random(8),
            'customer_name'    => 'Test Customer',
            'customer_phone'   => '01700000000',
            'customer_address' => 'Dhaka',
            'product_price'    => 100,
            'delivery_charge'  => 0,
            'paid_amount'      => 0,
            'total_amount'     => 100,
            'status'           => Order::STATUS_PENDING,
            'order_date'       => now(),
        ]);

        $order->orderItems()->create([
            'product_id'   => $product->id,
            'product_name' => $product->name,
            'unit_price'   => 100,
            'quantity'     => 2,
            'subtotal'     => 200,
        ]);

        $order->orderItems()->create([
            'product_id'      => $product->id,
            'variation_id'    => $variation->id,
            'variation_label' => 'Color: Black',
            'product_name'    => $product->name,
            'unit_price'      => 100,
            'quantity'        => 3,
            'subtotal'        => 300,
        ]);

        $this->enableStockSync();
        Queue::fake();

        $order->restoreStock();

        $this->assertSame(12, (int) $product->fresh()->stock);
        $this->assertSame(8, (int) $variation->fresh()->stock);
        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'ORDER-SKU-1' && $job->stock === 12);
        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'ORDER-VAR-1' && $job->stock === 8);

        Queue::fake();
        $order->decrementStock();

        $this->assertSame(10, (int) $product->fresh()->stock);
        $this->assertSame(5, (int) $variation->fresh()->stock);
        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'ORDER-SKU-1' && $job->stock === 10);
        Queue::assertPushed(PushStockToExternalJob::class, fn (PushStockToExternalJob $job) => $job->sku === 'ORDER-VAR-1' && $job->stock === 5);
    }

    public function test_webhook_updates_product_and_variation_stock_and_logs_unknown_skus(): void
    {
        $this->enableStockSync();

        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'HOOK-SKU-1', 'stock' => 5]);
        $variation = ProductVariation::query()->create([
            'product_id' => $product->id,
            'sku'        => 'HOOK-VAR-1',
            'price'      => 100,
            'stock'      => 1,
            'status'     => 1,
            'sort_order' => 1,
        ]);

        $this->withHeaders(['X-Stock-Sync-Key' => 'secret-key'])
            ->postJson('/api/stock-sync/webhook', [
                'items' => [
                    ['sku' => 'HOOK-SKU-1', 'stock' => 12, 'updated_at' => '2026-12-21T10:00:00Z'],
                    ['sku' => 'HOOK-VAR-1', 'stock' => 0],
                    ['sku' => 'UNKNOWN-SKU', 'stock' => 5],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.updated', 2)
            ->assertJsonPath('summary.unknown', 1);

        $this->assertSame(12, (int) $product->fresh()->stock);
        $this->assertNotNull($product->fresh()->stock_synced_at);
        $this->assertSame(0, (int) $variation->fresh()->stock);

        $this->assertDatabaseHas('stock_sync_logs', [
            'sku'       => 'UNKNOWN-SKU',
            'direction' => 'webhook',
            'status'    => StockSyncLog::STATUS_UNKNOWN_SKU,
        ]);

        // A second identical payload reports unchanged values.
        $this->withHeaders(['X-Stock-Sync-Key' => 'secret-key'])
            ->postJson('/api/stock-sync/webhook', ['sku' => 'HOOK-SKU-1', 'stock' => 12])
            ->assertOk()
            ->assertJsonPath('summary.unchanged', 1);
    }

    public function test_webhook_rejects_bad_credentials_and_disabled_sync(): void
    {
        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'HOOK-SKU-2', 'stock' => 5]);

        // Disabled by default.
        $this->withHeaders(['X-Stock-Sync-Key' => 'secret-key'])
            ->postJson('/api/stock-sync/webhook', ['sku' => 'HOOK-SKU-2', 'stock' => 2])
            ->assertStatus(503);

        $this->enableStockSync();

        $this->withHeaders(['X-Stock-Sync-Key' => 'wrong-key'])
            ->postJson('/api/stock-sync/webhook', ['sku' => 'HOOK-SKU-2', 'stock' => 2])
            ->assertStatus(401);

        $this->assertSame(5, (int) $product->fresh()->stock);
    }

    public function test_external_client_parses_responses_and_pushes_stock(): void
    {
        $this->enableStockSync();

        Http::fake([
            'https://stock.example.test/api/stock' => Http::response([
                'data' => [
                    ['sku' => 'A-1', 'stock' => 10, 'updated_at' => '2026-12-21T10:00:00Z'],
                    ['sku' => 'B-2', 'stock' => '4'],
                ],
            ]),
            'https://stock.example.test/api/stock/A-1' => Http::response([
                'data' => ['sku' => 'A-1', 'stock' => 10],
            ]),
            'https://stock.example.test/api/stock/MISSING' => Http::response(['message' => 'Not found'], 404),
            'https://stock.example.test/api/stock/PUSH-1' => Http::response([
                'data' => ['sku' => 'PUSH-1', 'stock' => 8, 'updated_at' => '2026-12-21T11:00:00Z'],
            ]),
        ]);

        $client = app(ExternalStockClient::class);

        $all = $client->fetchAll();
        $this->assertCount(2, $all);
        $this->assertSame(10, $all[0]['stock']);
        $this->assertSame(4, $all[1]['stock']);

        $this->assertSame(10, $client->fetchOne('A-1')['stock']);
        $this->assertNull($client->fetchOne('MISSING'));

        $pushed = $client->push('PUSH-1', 8);
        $this->assertSame(8, $pushed['stock']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'https://stock.example.test/api/stock/PUSH-1'
                && $request['stock'] === 8
                && $request->hasHeader('Authorization', 'Bearer secret-key');
        });
    }

    public function test_sync_all_updates_matching_skus_and_reports_summary(): void
    {
        $this->enableStockSync();

        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'PULL-SKU-1', 'stock' => 10]);
        $variation = ProductVariation::query()->create([
            'product_id' => $product->id,
            'sku'        => 'PULL-VAR-1',
            'price'      => 100,
            'stock'      => 3,
            'status'     => 1,
            'sort_order' => 1,
        ]);
        $localOnly = $this->product($category, ['sku' => 'LOCAL-ONLY-1', 'stock' => 6]);

        Http::fake([
            'https://stock.example.test/api/stock' => Http::response([
                'data' => [
                    ['sku' => 'PULL-SKU-1', 'stock' => 4, 'updated_at' => '2026-12-21T10:00:00Z'],
                    ['sku' => 'PULL-VAR-1', 'stock' => 9],
                    ['sku' => 'NOT-LOCAL', 'stock' => 2],
                ],
            ]),
        ]);

        $summary = app(StockSyncService::class)->syncAll();

        $this->assertSame(2, $summary['updated']);
        $this->assertSame(1, $summary['unknown']);
        $this->assertSame(1, $summary['not_in_stock_app']);
        $this->assertSame(4, (int) $product->fresh()->stock);
        $this->assertSame(9, (int) $variation->fresh()->stock);
        $this->assertSame(6, (int) $localOnly->fresh()->stock, 'Local SKUs unknown to the stock app must stay unchanged');

        $this->assertDatabaseHas('stock_sync_logs', ['sku' => 'NOT-LOCAL', 'direction' => 'sync_all', 'status' => StockSyncLog::STATUS_UNKNOWN_SKU]);
        $this->assertDatabaseHas('stock_sync_logs', ['direction' => 'sync_all', 'status' => StockSyncLog::STATUS_SUCCESS]);
    }

    public function test_admin_can_sync_single_product_and_variation_from_stock_app(): void
    {
        $this->enableStockSync();

        $category = $this->category();
        $product  = $this->product($category, [
            'sku'          => 'ONE-SKU-1',
            'stock'        => 5,
            'product_type' => Product::PRODUCT_TYPE_VARIANT,
        ]);
        $variation = ProductVariation::query()->create([
            'product_id' => $product->id,
            'sku'        => 'ONE-VAR-1',
            'price'      => 100,
            'stock'      => 2,
            'status'     => 1,
            'sort_order' => 1,
        ]);

        Http::fake([
            'https://stock.example.test/api/stock/ONE-SKU-1' => Http::response(['data' => ['sku' => 'ONE-SKU-1', 'stock' => 22]]),
            'https://stock.example.test/api/stock/ONE-VAR-1' => Http::response(['data' => ['sku' => 'ONE-VAR-1', 'stock' => 7]]),
        ]);

        $this->actingAs($this->admin())
            ->post(route('product.sync-stock', $product->id))
            ->assertRedirect();

        $this->assertSame(22, (int) $product->fresh()->stock);
        $this->assertSame(7, (int) $variation->fresh()->stock);
        $this->assertDatabaseHas('stock_sync_logs', ['sku' => 'ONE-SKU-1', 'direction' => 'sync_product', 'status' => StockSyncLog::STATUS_SUCCESS]);
        $this->assertDatabaseHas('stock_sync_logs', ['sku' => 'ONE-VAR-1', 'direction' => 'sync_product', 'status' => StockSyncLog::STATUS_SUCCESS]);
    }

    public function test_admin_stock_sync_page_and_sync_all_button(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('stock-sync.index'))
            ->assertOk()
            ->assertSee('Stock Sync with External App')
            ->assertSee('Sync All Stock')
            ->assertSee('STOCK_SYNC_BASE_URL')
            ->assertSee('data-confirm-title="Sync all stock?"', false)
            ->assertSee('window.swalConfirmAction', false);

        $this->actingAs($admin)
            ->get(route('product.edit', $this->product($this->category(), ['sku' => 'EDIT-SKU-1'])->id))
            ->assertOk()
            ->assertSee('Sync Stock')
            ->assertSee('data-confirm-title="Sync product stock?"', false);

        $this->enableStockSync();
        Queue::fake();

        $this->actingAs($admin)
            ->post(route('stock-sync.all'))
            ->assertRedirect(route('stock-sync.index'));

        Queue::assertPushed(SyncAllStockJob::class);
    }

    public function test_pull_command_updates_local_stock_and_respects_disable_switch(): void
    {
        $category = $this->category();
        $product  = $this->product($category, ['sku' => 'CMD-SKU-1', 'stock' => 3]);

        // Disabled: command is a no-op.
        $this->artisan('stock-sync:pull')->assertSuccessful();
        $this->assertSame(3, (int) $product->fresh()->stock);

        $this->enableStockSync();

        Http::fake([
            'https://stock.example.test/api/stock' => Http::response([
                'data' => [['sku' => 'CMD-SKU-1', 'stock' => 14]],
            ]),
        ]);

        $this->artisan('stock-sync:pull')->assertSuccessful();

        $this->assertSame(14, (int) $product->fresh()->stock);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function enableStockSync(): void
    {
        Queue::fake();

        config([
            'stock_sync.enabled'   => true,
            'stock_sync.base_url'  => 'https://stock.example.test',
            'stock_sync.api_key'   => 'secret-key',
            'stock_sync.timeout'   => 15,
            'stock_sync.auto_push' => true,
            'stock_sync.auto_pull' => true,
        ]);
    }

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
            'stock'             => 5,
            'status'            => Product::STATUS_ACTIVE,
            'sort_order'        => 1,
        ], $attributes));
    }
}
