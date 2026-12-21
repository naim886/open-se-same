<?php

namespace App\Console\Commands;

use App\Services\StockSync\StockSyncService;
use Illuminate\Console\Command;
use Throwable;

class PullStockSync extends Command
{
    protected $signature = 'stock-sync:pull';

    protected $description = 'Pull stock quantities from the external stock management app and update matching SKUs';

    public function handle(StockSyncService $service): int
    {
        if (! $service->enabled() || ! (bool) config('stock_sync.auto_pull', true)) {
            $this->info('Stock sync is disabled or automatic pull is turned off.');

            return self::SUCCESS;
        }

        try {
            $summary = $service->syncAll();
            $this->info('Stock sync completed: ' . ($summary['message'] ?? ''));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Stock sync failed: ' . $e->getMessage());
            app_error_log('Stock Sync Pull Command', $e);

            return self::FAILURE;
        }
    }
}
