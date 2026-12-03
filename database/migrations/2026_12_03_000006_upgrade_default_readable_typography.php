<?php

declare(strict_types=1);

use App\Services\AppSettingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        // Upgrade default legacy typography (Plus Jakarta 14px -> Inter 15px) for easier reading
        DB::table('app_settings')
            ->where('key', 'font_family')
            ->where('value', 'plus_jakarta')
            ->update(['value' => 'inter', 'updated_at' => now()]);

        DB::table('app_settings')
            ->where('key', 'font_size')
            ->where('value', '14')
            ->update(['value' => '15', 'updated_at' => now()]);

        app(AppSettingService::class)->clearCache();
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        DB::table('app_settings')
            ->where('key', 'font_family')
            ->where('value', 'inter')
            ->update(['value' => 'plus_jakarta', 'updated_at' => now()]);

        DB::table('app_settings')
            ->where('key', 'font_size')
            ->where('value', '15')
            ->update(['value' => '14', 'updated_at' => now()]);

        app(AppSettingService::class)->clearCache();
    }
};
