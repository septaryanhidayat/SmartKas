<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coa_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20); // asset | liability | net_asset | revenue | expense
            $table->string('normal_balance', 10); // debit | credit
            $table->foreignId('parent_id')->nullable()->constrained('coa_accounts')->nullOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('journal_number', 50)->unique();
            $table->date('entry_date');
            $table->string('source_type', 80)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 255);
            $table->unsignedBigInteger('total_debit');
            $table->unsignedBigInteger('total_credit');
            $table->string('status', 20)->default('posted'); // posted | void
            $table->boolean('is_auto')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'entry_date']);
            $table->index(['source_type', 'source_id']);
            $table->index(['status', 'entry_date']);
        });

        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->cascadeOnDelete();
            $table->foreignId('coa_account_id')->constrained('coa_accounts')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 255)->nullable();
            $table->timestamps();

            $table->index(['coa_account_id', 'journal_entry_id']);
            $table->index(['unit_id', 'coa_account_id']);
        });

        Schema::create('cash_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number', 50)->unique();
            $table->foreignId('from_unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->foreignId('to_unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->foreignId('from_cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('to_cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->dateTime('transfer_date');
            $table->unsignedBigInteger('amount');
            $table->string('transfer_type', 30)->default('internal_transfer');
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['transfer_date', 'transfer_type']);
        });

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('coa_account_id')->constrained('coa_accounts')->restrictOnDelete();
            $table->string('transaction_number', 50)->unique();
            $table->dateTime('transaction_date');
            $table->string('type', 20); // income | expense
            $table->unsignedBigInteger('amount');
            $table->string('counterparty', 150)->nullable();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'transaction_date']);
            $table->index(['type', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
        Schema::dropIfExists('cash_transfers');
        Schema::dropIfExists('journal_entry_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('coa_accounts');
    }
};
