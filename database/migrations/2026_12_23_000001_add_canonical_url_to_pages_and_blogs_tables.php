<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', static function (Blueprint $table) {
            $table->string('canonical_url', 255)->nullable()->after('meta_description');
        });

        Schema::table('blogs', static function (Blueprint $table) {
            $table->string('canonical_url', 255)->nullable()->after('meta_description');
        });
    }

    public function down(): void
    {
        Schema::table('blogs', static function (Blueprint $table) {
            $table->dropColumn('canonical_url');
        });

        Schema::table('pages', static function (Blueprint $table) {
            $table->dropColumn('canonical_url');
        });
    }
};
