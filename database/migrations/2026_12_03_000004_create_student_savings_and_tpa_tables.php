<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->bigInteger('savings_balance')->default(0)->after('enrolled_at');
        });

        Schema::create('student_savings_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->string('reference_number', 50)->unique();
            $table->dateTime('transaction_date');
            $table->string('type', 20); // deposit | withdrawal | opening_balance
            $table->unsignedBigInteger('amount');
            $table->bigInteger('balance_before');
            $table->bigInteger('balance_after');
            $table->string('depositor_name', 150)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'transaction_date']);
            $table->index(['student_id', 'transaction_date']);
        });

        Schema::create('tpa_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('package_type', 30)->default('full_day'); // full_day | half_day | daily | custom
            $table->string('package_name', 100);
            $table->unsignedBigInteger('default_monthly_fee')->default(0);
            $table->unsignedBigInteger('daily_rate')->default(0);
            $table->date('joined_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'is_active']);
            $table->index(['student_id', 'is_active']);
        });

        Schema::create('tpa_billings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tpa_enrollment_id')->nullable()->constrained('tpa_enrollments')->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->unsignedTinyInteger('billing_month');
            $table->unsignedSmallInteger('billing_year');
            $table->string('package_type', 30)->default('full_day');
            $table->unsignedTinyInteger('attendance_days')->nullable();
            $table->unsignedBigInteger('base_fee')->default(0);
            $table->unsignedBigInteger('meal_fee')->default(0);
            $table->unsignedBigInteger('overtime_fee')->default(0);
            $table->unsignedBigInteger('other_fee')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_id', 'billing_year', 'billing_month']);
            $table->index(['student_id', 'billing_year', 'billing_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tpa_billings');
        Schema::dropIfExists('tpa_enrollments');
        Schema::dropIfExists('student_savings_transactions');

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('savings_balance');
        });
    }
};
