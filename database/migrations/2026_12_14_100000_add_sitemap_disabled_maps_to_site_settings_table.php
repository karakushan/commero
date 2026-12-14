<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('site_settings', 'sitemap_disabled_maps')) {
            return;
        }

        Schema::table('site_settings', function (Blueprint $table): void {
            // Keys of commero.sitemap.maps switched off in the admin; null = all enabled.
            $table->json('sitemap_disabled_maps')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('site_settings', 'sitemap_disabled_maps')) {
            return;
        }

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn('sitemap_disabled_maps');
        });
    }
};
