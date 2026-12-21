<?php

namespace App\Jobs;

use App\Services\StockSync\StockSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PushStockToExternalJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 30;

    public function __construct(
        public string $sku,
        public int $stock,
        public ?string $modelClass = null,
        public ?int $modelId = null,
        public ?int $previousStock = null,
    ) {
        $this->afterCommit = true;
    }

    public function handle(StockSyncService $service): void
    {
        $service->pushStock($this->sku, $this->stock, $this->modelClass, $this->modelId, $this->previousStock);
    }
}
