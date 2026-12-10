<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_categories', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->decimal('discount_amount', 10, 2)->default(0)
                ->comment('Percentage (when discount_type=percent) or Taka off (when fixed)');
            $table->timestamps();

            $table->unique(['flash_sale_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_categories');
    }
};
