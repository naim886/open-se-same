<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', static function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->nullable()->after('sort_order')
                ->comment('Percentage off applied to this category and every child category');
        });

        Schema::table('flash_sales', static function (Blueprint $table) {
            $table->string('discount_type', 10)->default('percent')->after('name')
                ->comment('percent or fixed — how category discount amounts are interpreted');
        });
    }

    public function down(): void
    {
        Schema::table('categories', static function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });

        Schema::table('flash_sales', static function (Blueprint $table) {
            $table->dropColumn('discount_type');
        });
    }
};
