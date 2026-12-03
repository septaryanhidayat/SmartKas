<?php

declare(strict_types=1);

use App\Services\AccountingInitializerService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('units') && DB::table('units')->exists()) {
            app(AccountingInitializerService::class)->ensureDefaults();
        }
    }

    public function down(): void
    {
        // Data seed migration intentionally keeps records on rollback unless tables are dropped.
    }
};
