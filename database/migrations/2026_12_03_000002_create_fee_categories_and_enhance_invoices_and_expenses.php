<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('coa_account_id')->nullable()->constrained('coa_accounts')->nullOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('fee_components', function (Blueprint $table) {
            $table->foreignId('fee_category_id')->nullable()->after('academic_year_id')->constrained('fee_categories')->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('fee_category_id')->nullable()->after('fee_component_id')->constrained('fee_categories')->nullOnDelete();
            $table->string('custom_title', 150)->nullable()->after('invoice_number');
            $table->boolean('is_free_bill')->default(false)->after('custom_title');
            $table->unsignedBigInteger('fee_component_id')->nullable()->change();
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->after('id')->constrained('units')->nullOnDelete();
            $table->foreignId('coa_account_id')->nullable()->after('unit_id')->constrained('coa_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coa_account_id');
            $table->dropConstrainedForeignId('unit_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_category_id');
            $table->dropColumn(['custom_title', 'is_free_bill']);
        });

        Schema::table('fee_components', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_category_id');
        });

        Schema::dropIfExists('fee_categories');
    }
};
