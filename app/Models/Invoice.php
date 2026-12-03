<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Invoice extends Model
{
    use BelongsToUnit, HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'unit_id',
        'student_id',
        'fee_component_id',
        'fee_category_id',
        'academic_year_id',
        'invoice_number',
        'custom_title',
        'is_free_bill',
        'billing_month',
        'billing_year',
        'due_date',
        'gross_amount',
        'discount_amount',
        'net_amount',
        'paid_amount',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_free_bill' => 'boolean',
            'billing_month' => 'integer',
            'billing_year' => 'integer',
            'due_date' => 'date',
            'gross_amount' => 'integer',
            'discount_amount' => 'integer',
            'net_amount' => 'integer',
            'paid_amount' => 'integer',
            'status' => InvoiceStatus::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['invoice_number', 'gross_amount', 'discount_amount', 'net_amount', 'paid_amount', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function feeComponent(): BelongsTo
    {
        return $this->belongsTo(FeeComponent::class)->withTrashed();
    }

    public function feeCategory(): BelongsTo
    {
        return $this->belongsTo(FeeCategory::class)->withTrashed();
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function paymentItems(): HasMany
    {
        return $this->hasMany(PaymentItem::class);
    }

    protected function displayTitle(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->custom_title ?: ($this->feeComponent?->name ?? $this->notes ?? 'Tagihan Siswa')
        );
    }

    protected function displayCategoryName(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->feeCategory?->name ?? $this->feeComponent?->feeCategory?->name ?? 'Lainnya'
        );
    }

    protected function remainingAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => max(0, (int) $this->net_amount - (int) $this->paid_amount)
        );
    }
}
