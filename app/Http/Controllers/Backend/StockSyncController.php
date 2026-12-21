<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAllStockJob;
use App\Models\Product;
use App\Models\StockSyncLog;
use App\Services\StockSync\ExternalStockClient;
use App\Services\StockSync\StockSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class StockSyncController extends Controller
{
    public function index(): View
    {
        $cms_content = [
            'page_title'   => 'Stock Sync',
            'module'       => 'Stock Sync',
            'module_url'   => route('stock-sync.index'),
            'sub_module'   => 'Log',
            'button_title' => 'Product List',
            'button_url'   => route('product.index'),
            'type'         => 'list',
        ];

        $logs = StockSyncLog::query()
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $summary    = Cache::get(StockSyncService::SUMMARY_CACHE_KEY);
        $enabled    = (bool) config('stock_sync.enabled', false);
        $client     = app(ExternalStockClient::class);
        $configured = $client->isConfigured();
        $webhookUrl = url('/api/stock-sync/webhook');
        $baseUrl    = $client->baseUrl();
        $autoPush   = (bool) config('stock_sync.auto_push', true);
        $autoPull   = (bool) config('stock_sync.auto_pull', true);

        return view('backend.modules.stock-sync.index', compact(
            'cms_content',
            'logs',
            'summary',
            'enabled',
            'configured',
            'webhookUrl',
            'baseUrl',
            'autoPush',
            'autoPull'
        ));
    }

    public function syncAll(): RedirectResponse
    {
        $service = app(StockSyncService::class);

        if (! $service->enabled()) {
            return back()->with('error', 'Stock sync is disabled or not configured. Set STOCK_SYNC_ENABLED, STOCK_SYNC_BASE_URL and STOCK_SYNC_API_KEY in .env, then run php artisan config:clear.');
        }

        try {
            SyncAllStockJob::dispatch();

            if (config('queue.default') === 'sync') {
                $summary = Cache::get(StockSyncService::SUMMARY_CACHE_KEY);

                return redirect()->route('stock-sync.index')
                    ->with('success', 'Stock sync completed. ' . ($summary['message'] ?? ''));
            }

            return redirect()->route('stock-sync.index')
                ->with('success', 'Stock sync started in the background. Refresh the log to see the results.');
        } catch (Throwable $e) {
            app_error_log('Stock Sync All', $e);

            return redirect()->route('stock-sync.index')
                ->with('error', 'Could not start stock sync: ' . $e->getMessage());
        }
    }

    public function syncProduct(Product $product): RedirectResponse
    {
        $service = app(StockSyncService::class);

        if (! $service->enabled()) {
            return back()->with('error', 'Stock sync is disabled or not configured. Set STOCK_SYNC_ENABLED, STOCK_SYNC_BASE_URL and STOCK_SYNC_API_KEY in .env, then run php artisan config:clear.');
        }

        try {
            $summary = $service->syncProduct($product);

            if (! empty($summary['missing_sku'])) {
                return back()->with('error', 'This product has no SKU to sync. Add a SKU (or variation SKUs) first.');
            }

            $message = 'Stock sync for "' . $product->name . '": ' . $summary['message'];

            if ((int) ($summary['failed'] ?? 0) > 0 && (int) ($summary['updated'] ?? 0) === 0 && (int) ($summary['unchanged'] ?? 0) === 0) {
                return back()->with('error', $message);
            }

            return back()->with('success', $message);
        } catch (Throwable $e) {
            app_error_log('Stock Sync Product', $e);

            return back()->with('error', 'Stock sync failed: ' . $e->getMessage());
        }
    }
}
