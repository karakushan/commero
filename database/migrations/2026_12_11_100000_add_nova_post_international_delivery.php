<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('site_settings', 'nova_post_api_key')) {
            Schema::table('site_settings', function (Blueprint $table): void {
                $table->text('nova_post_api_key')->nullable()->after('nova_poshta_api_key');
            });
        }

        if (! Schema::hasColumn('shipping_methods', 'country_code')) {
            Schema::table('shipping_methods', function (Blueprint $table): void {
                $table->string('country_code', 2)->nullable()->after('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipping_methods', 'country_code')) {
            Schema::table('shipping_methods', function (Blueprint $table): void {
                $table->dropColumn('country_code');
            });
        }

        if (Schema::hasColumn('site_settings', 'nova_post_api_key')) {
            Schema::table('site_settings', function (Blueprint $table): void {
                $table->dropColumn('nova_post_api_key');
            });
        }
    }
};
