<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', static function (Blueprint $table) {
            $table->timestamp('stock_synced_at')->nullable()->after('stock');
            $table->string('stock_sync_status', 20)->nullable()->after('stock_synced_at');
        });

        Schema::table('product_variations', static function (Blueprint $table) {
            $table->timestamp('stock_synced_at')->nullable()->after('stock');
            $table->string('stock_sync_status', 20)->nullable()->after('stock_synced_at');
        });

        Schema::create('stock_sync_logs', static function (Blueprint $table) {
            $table->id();
            $table->string('sku')->nullable()->index();
            $table->string('syncable_type')->nullable();
            $table->unsignedBigInteger('syncable_id')->nullable();
            $table->string('direction', 20); // push, pull, webhook, sync_all, sync_product
            $table->integer('local_before')->nullable();
            $table->integer('local_after')->nullable();
            $table->integer('remote_value')->nullable();
            $table->string('status', 30); // success, unchanged, failed, unknown_sku, missing_sku, conflict
            $table->text('message')->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamps();

            $table->index(['syncable_type', 'syncable_id']);
            $table->index(['direction', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_sync_logs');

        Schema::table('product_variations', static function (Blueprint $table) {
            $table->dropColumn(['stock_synced_at', 'stock_sync_status']);
        });

        Schema::table('products', static function (Blueprint $table) {
            $table->dropColumn(['stock_synced_at', 'stock_sync_status']);
        });
    }
};
