<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\StockSync\StockSyncService;

class ProductObserver
{
    public function saved(Product $product): void
    {
        if (StockSyncService::isApplyingRemote()) {
            return;
        }

        if (! $product->wasRecentlyCreated && ! $product->wasChanged('stock') && ! $product->wasChanged('sku')) {
            return;
        }

        $previous = $product->wasChanged('stock') ? $product->getOriginal('stock') : null;

        app(StockSyncService::class)->queuePushForModel(
            $product,
            is_numeric($previous) ? (int) $previous : null
        );
    }
}
