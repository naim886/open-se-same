<?php

namespace App\Observers;

use App\Models\ProductVariation;
use App\Services\StockSync\StockSyncService;

class ProductVariationObserver
{
    public function saved(ProductVariation $variation): void
    {
        if (StockSyncService::isApplyingRemote()) {
            return;
        }

        if (! $variation->wasRecentlyCreated && ! $variation->wasChanged('stock') && ! $variation->wasChanged('sku')) {
            return;
        }

        $previous = $variation->wasChanged('stock') ? $variation->getOriginal('stock') : null;

        app(StockSyncService::class)->queuePushForModel(
            $variation,
            is_numeric($previous) ? (int) $previous : null
        );
    }
}
