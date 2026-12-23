<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'primary_photo_alt')) {
                $table->string('primary_photo_alt')->nullable()->after('primary_photo');
            }
            if (! Schema::hasColumn('products', 'og_image_alt')) {
                $table->string('og_image_alt')->nullable()->after('og_image');
            }
        });

        Schema::table('product_variations', function (Blueprint $table) {
            if (! Schema::hasColumn('product_variations', 'image_alt')) {
                $table->string('image_alt')->nullable()->after('image');
            }
        });

        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'image_alt')) {
                $table->string('image_alt')->nullable()->after('image');
            }
            if (! Schema::hasColumn('banners', 'mobile_image_alt')) {
                $table->string('mobile_image_alt')->nullable()->after('mobile_image');
            }
        });

        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'icon_alt')) {
                $table->string('icon_alt')->nullable()->after('icon');
            }
            if (! Schema::hasColumn('categories', 'banner_alt')) {
                $table->string('banner_alt')->nullable()->after('banner');
            }
            if (! Schema::hasColumn('categories', 'mobile_banner_alt')) {
                $table->string('mobile_banner_alt')->nullable()->after('mobile_banner');
            }
        });

        Schema::table('brands', function (Blueprint $table) {
            if (! Schema::hasColumn('brands', 'logo_alt')) {
                $table->string('logo_alt')->nullable()->after('logo');
            }
            if (! Schema::hasColumn('brands', 'banner_alt')) {
                $table->string('banner_alt')->nullable()->after('banner');
            }
            if (! Schema::hasColumn('brands', 'mobile_banner_alt')) {
                $table->string('mobile_banner_alt')->nullable()->after('mobile_banner');
            }
        });

        Schema::table('blogs', function (Blueprint $table) {
            if (! Schema::hasColumn('blogs', 'cover_photo_alt')) {
                $table->string('cover_photo_alt')->nullable()->after('cover_photo');
            }
        });

        Schema::table('pages', function (Blueprint $table) {
            if (! Schema::hasColumn('pages', 'cover_photo_alt')) {
                $table->string('cover_photo_alt')->nullable()->after('cover_photo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['primary_photo_alt', 'og_image_alt']);
        });

        Schema::table('product_variations', function (Blueprint $table) {
            $table->dropColumn('image_alt');
        });

        Schema::table('banners', function (Blueprint $table) {
            $table->dropColumn(['image_alt', 'mobile_image_alt']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['icon_alt', 'banner_alt', 'mobile_banner_alt']);
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['logo_alt', 'banner_alt', 'mobile_banner_alt']);
        });

        Schema::table('blogs', function (Blueprint $table) {
            $table->dropColumn('cover_photo_alt');
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('cover_photo_alt');
        });
    }
};
