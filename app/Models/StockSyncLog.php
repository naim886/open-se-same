<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockSyncLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'remote_updated_at' => 'datetime',
    ];

    public const STATUS_SUCCESS      = 'success';
    public const STATUS_UNCHANGED    = 'unchanged';
    public const STATUS_FAILED       = 'failed';
    public const STATUS_UNKNOWN_SKU  = 'unknown_sku';
    public const STATUS_MISSING_SKU  = 'missing_sku';
    public const STATUS_CONFLICT     = 'conflict';
}
