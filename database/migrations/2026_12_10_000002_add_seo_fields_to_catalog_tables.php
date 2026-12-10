<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', static function (Blueprint $table) {
            $table->longText('description')->nullable()->after('short_description');
            $table->string('meta_title', 255)->nullable()->after('description');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->string('canonical_url', 255)->nullable()->after('meta_description');
        });

        Schema::table('brands', static function (Blueprint $table) {
            $table->longText('description')->nullable()->after('short_description');
            $table->string('meta_title', 255)->nullable()->after('description');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->string('canonical_url', 255)->nullable()->after('meta_description');
        });

        Schema::table('products', static function (Blueprint $table) {
            $table->string('canonical_url', 255)->nullable()->after('meta_description');
        });
    }

    public function down(): void
    {
        Schema::table('categories', static function (Blueprint $table) {
            $table->dropColumn(['description', 'meta_title', 'meta_description', 'canonical_url']);
        });

        Schema::table('brands', static function (Blueprint $table) {
            $table->dropColumn(['description', 'meta_title', 'meta_description', 'canonical_url']);
        });

        Schema::table('products', static function (Blueprint $table) {
            $table->dropColumn('canonical_url');
        });
    }
};
