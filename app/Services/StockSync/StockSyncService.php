<?php

namespace App\Services\StockSync;

use App\Jobs\PushStockToExternalJob;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockSyncLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Coordinates two-way stock synchronisation with the external Stock Management app.
 *
 * Unique key: SKU (products.sku for simple products, product_variations.sku for variants).
 */
class StockSyncService
{
    public const SUMMARY_CACHE_KEY = 'stock_sync:last_summary';

    /** True while a remote value is being written locally, so observers do not push it back. */
    private static bool $applyingRemote = false;

    public function __construct(private readonly ExternalStockClient $client)
    {
    }

    public static function isApplyingRemote(): bool
    {
        return self::$applyingRemote;
    }

    public function enabled(): bool
    {
        return (bool) config('stock_sync.enabled', false) && $this->client->isConfigured();
    }

    public function autoPushEnabled(): bool
    {
        return $this->enabled() && (bool) config('stock_sync.auto_push', true);
    }

    /**
     * Called by model observers whenever local stock/SKU is saved.
     */
    public function queuePushForModel(Product|ProductVariation $model, ?int $previousStock = null): void
    {
        if (self::$applyingRemote) {
            return;
        }

        if (! $this->autoPushEnabled()) {
            return;
        }

        $sku = trim((string) ($model->sku ?? ''));

        if ($sku === '') {
            return;
        }

        $stock = max(0, (int) ($model->stock ?? 0));

        DB::table($model->getTable())
            ->where('id', $model->getKey())
            ->update(['stock_sync_status' => 'pending']);

        PushStockToExternalJob::dispatch(
            $sku,
            $stock,
            $model::class,
            (int) $model->getKey(),
            $previousStock
        );
    }

    /**
     * Queue a push for a product after a bulk DB stock update (e.g. order placement).
     */
    public function queuePushProductId(int $productId): void
    {
        if (self::$applyingRemote || ! $this->autoPushEnabled()) {
            return;
        }

        $row = DB::table('products')->where('id', $productId)->first(['id', 'sku', 'stock']);

        if (! $row || $row->stock === null || trim((string) $row->sku) === '') {
            return;
        }

        $sku = trim((string) $row->sku);

        DB::table('products')->where('id', $productId)->update(['stock_sync_status' => 'pending']);

        PushStockToExternalJob::dispatch($sku, max(0, (int) $row->stock), Product::class, (int) $row->id);
    }

    /**
     * Queue a push for a variation after a bulk DB stock update (e.g. order placement).
     */
    public function queuePushVariationId(int $variationId): void
    {
        if (self::$applyingRemote || ! $this->autoPushEnabled()) {
            return;
        }

        $row = DB::table('product_variations')->where('id', $variationId)->whereNull('deleted_at')->first(['id', 'sku', 'stock']);

        if (! $row || $row->stock === null || trim((string) $row->sku) === '') {
            return;
        }

        $sku = trim((string) $row->sku);

        DB::table('product_variations')->where('id', $variationId)->update(['stock_sync_status' => 'pending']);

        PushStockToExternalJob::dispatch($sku, max(0, (int) $row->stock), ProductVariation::class, (int) $row->id);
    }

    /**
     * Execute a local -> remote push (called from the queued job).
     *
     * @throws Throwable
     */
    public function pushStock(
        string $sku,
        int $stock,
        ?string $modelClass = null,
        ?int $modelId = null,
        ?int $previousStock = null
    ): void {
        if (! $this->enabled()) {
            return;
        }

        $stock = max(0, $stock);

        try {
            $remote      = $this->client->push($sku, $stock);
            $remoteStock = (int) ($remote['stock'] ?? $stock);

            $this->markSynced($modelClass, $modelId, $sku, 'synced');

            $message = 'Stock pushed to stock app.';

            if ($remoteStock !== $stock) {
                $message .= " Stock app reported {$remoteStock} instead of {$stock}.";
            }

            $this->writeLog([
                'sku'               => $sku,
                'syncable_type'     => $modelClass,
                'syncable_id'       => $modelId,
                'direction'         => 'push',
                'local_before'      => $previousStock,
                'local_after'       => $stock,
                'remote_value'      => $remoteStock,
                'status'            => StockSyncLog::STATUS_SUCCESS,
                'message'           => $message,
                'remote_updated_at' => $this->parseDate($remote['updated_at'] ?? null),
            ]);
        } catch (Throwable $e) {
            $this->markSynced($modelClass, $modelId, $sku, 'error');

            $this->writeLog([
                'sku'           => $sku,
                'syncable_type' => $modelClass,
                'syncable_id'   => $modelId,
                'direction'     => 'push',
                'local_before'  => $previousStock,
                'local_after'   => $stock,
                'status'        => StockSyncLog::STATUS_FAILED,
                'message'       => Str::limit($e->getMessage(), 1000),
            ]);

            throw $e;
        }
    }

    /**
     * Pull every SKU from the stock app and update matching local products/variations.
     *
     * @return array<string, mixed>
     */
    public function syncAll(): array
    {
        if (! $this->enabled()) {
            throw new StockSyncException('Stock sync is disabled or not configured.');
        }

        $summary = [
            'direction'         => 'sync_all',
            'total_remote'      => 0,
            'updated'           => 0,
            'unchanged'         => 0,
            'unknown'           => 0,
            'duplicates'        => 0,
            'failed'            => 0,
            'not_in_stock_app'  => 0,
            'completed_at'      => now()->toDateTimeString(),
        ];

        try {
            $remoteItems = $this->client->fetchAll();
        } catch (Throwable $e) {
            $summary['failed']  = 1;
            $summary['error']   = $e->getMessage();
            $summary['message'] = 'Stock sync failed: ' . Str::limit($e->getMessage(), 300);

            $this->writeLog([
                'direction' => 'sync_all',
                'status'    => StockSyncLog::STATUS_FAILED,
                'message'   => $summary['message'],
            ]);

            Cache::put(self::SUMMARY_CACHE_KEY, $summary, now()->addDays(30));

            throw $e;
        }

        $local = $this->localSkuMap();
        $matchedSkus = [];

        foreach ($remoteItems as $item) {
            $summary['total_remote']++;
            $sku = trim((string) $item['sku']);

            if ($sku === '') {
                $summary['failed']++;
                continue;
            }

            if (! isset($local[$sku])) {
                $summary['unknown']++;

                $this->writeLog([
                    'sku'               => $sku,
                    'direction'         => 'sync_all',
                    'remote_value'      => (int) $item['stock'],
                    'status'            => StockSyncLog::STATUS_UNKNOWN_SKU,
                    'message'           => 'SKU does not exist in the shop.',
                    'remote_updated_at' => $this->parseDate($item['updated_at'] ?? null),
                ]);

                continue;
            }

            if (count($local[$sku]) > 1) {
                $summary['duplicates']++;

                $this->writeLog([
                    'sku'               => $sku,
                    'direction'         => 'sync_all',
                    'remote_value'      => (int) $item['stock'],
                    'status'            => StockSyncLog::STATUS_CONFLICT,
                    'message'           => 'SKU is duplicated between products / variations in the shop; skipped.',
                    'remote_updated_at' => $this->parseDate($item['updated_at'] ?? null),
                ]);

                continue;
            }

            $matchedSkus[$sku] = true;
            $entry = $local[$sku][0];
            $result = $this->applyRemoteEntry($entry, (int) $item['stock'], $item['updated_at'] ?? null, 'sync_all', false);

            if ($result === 'updated') {
                $summary['updated']++;
            } elseif ($result === 'unchanged') {
                $summary['unchanged']++;
            } else {
                $summary['failed']++;
            }
        }

        foreach (array_keys($local) as $localSku) {
            if (! isset($matchedSkus[$localSku])) {
                $summary['not_in_stock_app']++;
            }
        }

        $summary['message'] = sprintf(
            'Remote %d, updated %d, unchanged %d, unknown %d, duplicates %d, not in stock app %d.',
            $summary['total_remote'],
            $summary['updated'],
            $summary['unchanged'],
            $summary['unknown'],
            $summary['duplicates'],
            $summary['not_in_stock_app']
        );

        Cache::put(self::SUMMARY_CACHE_KEY, $summary, now()->addDays(30));

        $this->writeLog([
            'direction' => 'sync_all',
            'status'    => $summary['failed'] > 0 ? StockSyncLog::STATUS_FAILED : StockSyncLog::STATUS_SUCCESS,
            'message'   => $summary['message'],
        ]);

        return $summary;
    }

    /**
     * Pull the stock of one product (all of its SKUs, including variations) from the stock app.
     *
     * @return array<string, mixed>
     */
    public function syncProduct(Product $product): array
    {
        if (! $this->enabled()) {
            throw new StockSyncException('Stock sync is disabled or not configured.');
        }

        $product->loadMissing('activeVariations');

        $units = [];

        if (trim((string) $product->sku) !== '') {
            $units[] = [
                'sku'   => trim((string) $product->sku),
                'type'  => 'product',
                'id'    => (int) $product->id,
                'stock' => (int) ($product->stock ?? 0),
            ];
        }

        if ($product->isVariantProduct()) {
            foreach ($product->activeVariations as $variation) {
                if (trim((string) $variation->sku) !== '') {
                    $units[] = [
                        'sku'   => trim((string) $variation->sku),
                        'type'  => 'variation',
                        'id'    => (int) $variation->id,
                        'stock' => (int) ($variation->stock ?? 0),
                    ];
                }
            }
        }

        $summary = [
            'direction'    => 'sync_product',
            'product_id'   => (int) $product->id,
            'total'        => count($units),
            'updated'      => 0,
            'unchanged'    => 0,
            'unknown'      => 0,
            'failed'       => 0,
            'missing_sku'  => $units === [],
            'completed_at' => now()->toDateTimeString(),
        ];

        if ($summary['missing_sku']) {
            $this->writeLog([
                'syncable_type' => Product::class,
                'syncable_id'   => $product->id,
                'direction'     => 'sync_product',
                'status'        => StockSyncLog::STATUS_MISSING_SKU,
                'message'       => 'Product has no SKU (and no active variation has a SKU).',
            ]);

            $summary['message'] = 'This product has no SKU to sync.';

            return $summary;
        }

        foreach ($units as $unit) {
            $sku = $unit['sku'];

            try {
                $remote = $this->client->fetchOne($sku);

                if ($remote === null) {
                    $summary['unknown']++;

                    $this->writeLog([
                        'sku'           => $sku,
                        'syncable_type' => $unit['type'] === 'product' ? Product::class : ProductVariation::class,
                        'syncable_id'   => $unit['id'],
                        'direction'     => 'sync_product',
                        'local_after'   => $unit['stock'],
                        'status'        => StockSyncLog::STATUS_UNKNOWN_SKU,
                        'message'       => 'SKU was not found in the stock app.',
                    ]);

                    continue;
                }

                $entry = [
                    'type'   => $unit['type'],
                    'model'  => $unit['type'] === 'product'
                        ? Product::find($unit['id'])
                        : ProductVariation::find($unit['id']),
                    'before' => $unit['stock'],
                ];

                if (! $entry['model']) {
                    $summary['failed']++;
                    continue;
                }

                $result = $this->applyRemoteEntry($entry, (int) $remote['stock'], $remote['updated_at'] ?? null, 'sync_product', true);

                if ($result === 'updated') {
                    $summary['updated']++;
                } elseif ($result === 'unchanged') {
                    $summary['unchanged']++;
                } else {
                    $summary['failed']++;
                }
            } catch (Throwable $e) {
                $summary['failed']++;

                $this->writeLog([
                    'sku'           => $sku,
                    'syncable_type' => $unit['type'] === 'product' ? Product::class : ProductVariation::class,
                    'syncable_id'   => $unit['id'],
                    'direction'     => 'sync_product',
                    'local_after'   => $unit['stock'],
                    'status'        => StockSyncLog::STATUS_FAILED,
                    'message'       => Str::limit($e->getMessage(), 1000),
                ]);
            }
        }

        $summary['message'] = sprintf(
            'Synced %d SKU(s): updated %d, unchanged %d, not found %d, failed %d.',
            $summary['total'],
            $summary['updated'],
            $summary['unchanged'],
            $summary['unknown'],
            $summary['failed']
        );

        Cache::put(self::SUMMARY_CACHE_KEY, $summary, now()->addDays(30));

        $this->writeLog([
            'syncable_type' => Product::class,
            'syncable_id'   => $product->id,
            'direction'     => 'sync_product',
            'status'        => $summary['failed'] > 0 ? StockSyncLog::STATUS_FAILED : StockSyncLog::STATUS_SUCCESS,
            'message'       => $summary['message'],
        ]);

        return $summary;
    }

    /**
     * Apply a single SKU update from an incoming webhook.
     *
     * @return array{status: string, sku: string}
     */
    public function applyWebhookItem(string $sku, int $stock, ?string $updatedAt = null): array
    {
        $sku = trim($sku);

        $products   = Product::query()->where('sku', $sku)->get(['id']);
        $variations = ProductVariation::query()->where('sku', $sku)->get(['id']);

        $total = $products->count() + $variations->count();

        if ($total === 0) {
            $this->writeLog([
                'sku'               => $sku,
                'direction'         => 'webhook',
                'remote_value'      => max(0, $stock),
                'status'            => StockSyncLog::STATUS_UNKNOWN_SKU,
                'message'           => 'Webhook SKU does not exist in the shop.',
                'remote_updated_at' => $this->parseDate($updatedAt),
            ]);

            return ['status' => 'unknown', 'sku' => $sku];
        }

        if ($total > 1) {
            $this->writeLog([
                'sku'               => $sku,
                'direction'         => 'webhook',
                'remote_value'      => max(0, $stock),
                'status'            => StockSyncLog::STATUS_CONFLICT,
                'message'           => 'Webhook SKU is duplicated between products / variations; skipped.',
                'remote_updated_at' => $this->parseDate($updatedAt),
            ]);

            return ['status' => 'duplicate', 'sku' => $sku];
        }

        $entry = $products->isNotEmpty()
            ? [
                'type'   => 'product',
                'model'  => Product::find($products->first()->id),
                'before' => (int) (Product::find($products->first()->id)?->stock ?? 0),
            ]
            : [
                'type'   => 'variation',
                'model'  => ProductVariation::find($variations->first()->id),
                'before' => (int) (ProductVariation::find($variations->first()->id)?->stock ?? 0),
            ];

        if (! $entry['model']) {
            return ['status' => 'failed', 'sku' => $sku];
        }

        $result = $this->applyRemoteEntry($entry, $stock, $updatedAt, 'webhook', false);

        return ['status' => $result, 'sku' => $sku];
    }

    /**
     * @param  array{type:string, model:Product|ProductVariation, before:int}  $entry
     * @return string updated|unchanged|failed
     */
    private function applyRemoteEntry(
        array $entry,
        int $remoteStock,
        ?string $remoteUpdatedAt,
        string $direction,
        bool $logUnchanged
    ): string {
        $model        = $entry['model'];
        $remoteStock  = max(0, $remoteStock);
        $before       = (int) ($entry['before'] ?? ($model->stock ?? 0));
        $table        = $model->getTable();
        $modelClass   = $entry['type'] === 'product' ? Product::class : ProductVariation::class;

        if ($before === $remoteStock) {
            DB::table($table)->where('id', $model->getKey())->update([
                'stock_synced_at'   => now(),
                'stock_sync_status' => 'synced',
            ]);

            if ($logUnchanged) {
                $this->writeLog([
                    'sku'               => trim((string) $model->sku),
                    'syncable_type'     => $modelClass,
                    'syncable_id'       => $model->getKey(),
                    'direction'         => $direction,
                    'local_before'      => $before,
                    'local_after'       => $remoteStock,
                    'remote_value'      => $remoteStock,
                    'status'            => StockSyncLog::STATUS_UNCHANGED,
                    'message'           => 'Already in sync.',
                    'remote_updated_at' => $this->parseDate($remoteUpdatedAt),
                ]);
            }

            return 'unchanged';
        }

        $update = [
            'stock'             => $remoteStock,
            'stock_synced_at'   => now(),
            'stock_sync_status' => 'synced',
        ];

        if ($table === 'products') {
            $update['low_stock_notified_at'] = null;
        }

        DB::table($table)->where('id', $model->getKey())->update($update);

        $this->writeLog([
            'sku'               => trim((string) $model->sku),
            'syncable_type'     => $modelClass,
            'syncable_id'       => $model->getKey(),
            'direction'         => $direction,
            'local_before'      => $before,
            'local_after'       => $remoteStock,
            'remote_value'      => $remoteStock,
            'status'            => StockSyncLog::STATUS_SUCCESS,
            'message'           => 'Stock updated from stock app.',
            'remote_updated_at' => $this->parseDate($remoteUpdatedAt),
        ]);

        return 'updated';
    }

    /**
     * Local SKU map: sku => list of entries (more than one entry means a duplicate).
     *
     * @return array<string, array<int, array{type:string, model:Product|ProductVariation}>>
     */
    private function localSkuMap(): array
    {
        $map = [];

        foreach (Product::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['id', 'sku', 'stock']) as $product) {
            $sku = trim((string) $product->sku);

            if ($sku === '') {
                continue;
            }

            $map[$sku][] = ['type' => 'product', 'model' => $product];
        }

        foreach (ProductVariation::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['id', 'sku', 'stock']) as $variation) {
            $sku = trim((string) $variation->sku);

            if ($sku === '') {
                continue;
            }

            $map[$sku][] = ['type' => 'variation', 'model' => $variation];
        }

        return $map;
    }

    private function markSynced(?string $modelClass, ?int $modelId, string $sku, string $status): void
    {
        $update = ['stock_sync_status' => $status];

        if ($status === 'synced') {
            $update['stock_synced_at'] = now();
        }

        if ($modelClass && $modelId && in_array($modelClass, [Product::class, ProductVariation::class], true)) {
            DB::table((new $modelClass())->getTable())->where('id', $modelId)->update($update);

            return;
        }

        $product = Product::query()->where('sku', $sku)->first(['id']);
        if ($product) {
            DB::table('products')->where('id', $product->id)->update($update);

            return;
        }

        $variation = ProductVariation::query()->where('sku', $sku)->first(['id']);
        if ($variation) {
            DB::table('product_variations')->where('id', $variation->id)->update($update);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function writeLog(array $attributes): void
    {
        try {
            StockSyncLog::query()->create($attributes);
        } catch (Throwable $e) {
            app_error_log('Stock Sync Log', $e);
        }
    }

    private function parseDate(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
