<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_accounts', function (Blueprint $table) {
            $table->string('account_holder', 150)->nullable()->after('bank_name');
            $table->string('bank_branch', 100)->nullable()->after('account_holder');
            $table->boolean('show_on_invoice')->default(true)->after('is_active');
        });

        Schema::create('general_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('coa_account_id')->nullable()->constrained('coa_accounts')->restrictOnDelete();
            $table->string('bill_number', 50)->unique();
            $table->string('payer_name', 150);
            $table->string('payer_phone', 30)->nullable();
            $table->string('payer_type', 30)->default('umum'); // umum | instansi | guru | donatur
            $table->string('category_name', 100);
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->date('bill_date');
            $table->date('due_date');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('status', 20)->default('unpaid'); // unpaid | partial | paid | void
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'status']);
            $table->index(['unit_id', 'due_date']);
        });

        Schema::create('general_bill_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('general_bill_id')->constrained('general_bills')->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->string('receipt_number', 50)->unique();
            $table->dateTime('payment_date');
            $table->string('payment_method', 30)->default('cash');
            $table->unsignedBigInteger('amount');
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('completed');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('general_bill_payments');
        Schema::dropIfExists('general_bills');

        Schema::table('cash_accounts', function (Blueprint $table) {
            $table->dropColumn(['account_holder', 'bank_branch', 'show_on_invoice']);
        });
    }
};
