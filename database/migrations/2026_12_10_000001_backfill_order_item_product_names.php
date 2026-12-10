<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Orders created/edited in the admin panel never stored a product name, so the
 * invoice and label printed "Product #123". Backfill the snapshot from the
 * catalog for every historical line that still points at a product.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('order_items')
            ->where(static function ($query) {
                $query->whereNull('product_name')->orWhere('product_name', '');
            })
            ->whereNotNull('product_id')
            ->eachById(static function ($item) {
                $name = DB::table('products')->where('id', $item->product_id)->value('name');

                if ($name) {
                    DB::table('order_items')
                        ->where('id', $item->id)
                        ->update(['product_name' => $name]);
                }
            }, 200, 'id');
    }

    public function down(): void
    {
        // Backfilled names are a historical snapshot; keep them.
    }
};
