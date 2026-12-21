<?php

namespace App\Jobs;

use App\Models\StockSyncLog;
use App\Services\StockSync\StockSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SyncAllStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 80;

    public function handle(StockSyncService $service): void
    {
        $service->syncAll();
    }

    public function failed(Throwable $exception): void
    {
        try {
            StockSyncLog::query()->create([
                'direction' => 'sync_all',
                'status'    => StockSyncLog::STATUS_FAILED,
                'message'   => 'Sync all stock job failed: ' . \Illuminate\Support\Str::limit($exception->getMessage(), 500),
            ]);
        } catch (Throwable) {
            // Ignore secondary logging failures.
        }
    }
}
