<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GeneralBillStatus;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class GeneralBill extends Model
{
    use BelongsToUnit, HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'unit_id',
        'coa_account_id',
        'bill_number',
        'payer_name',
        'payer_phone',
        'payer_type',
        'category_name',
        'title',
        'description',
        'bill_date',
        'due_date',
        'amount',
        'paid_amount',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'due_date' => 'date',
            'amount' => 'integer',
            'paid_amount' => 'integer',
            'status' => GeneralBillStatus::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['bill_number', 'amount', 'paid_amount', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function coaAccount(): BelongsTo
    {
        return $this->belongsTo(CoaAccount::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(GeneralBillPayment::class);
    }

    protected function remainingAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => max(0, (int) $this->amount - (int) $this->paid_amount)
        );
    }
}
