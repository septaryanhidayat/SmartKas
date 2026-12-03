<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TpaPackageType;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TpaBilling extends Model
{
    use BelongsToUnit, HasFactory, SoftDeletes;

    protected $fillable = [
        'tpa_enrollment_id',
        'unit_id',
        'student_id',
        'invoice_id',
        'billing_month',
        'billing_year',
        'package_type',
        'attendance_days',
        'base_fee',
        'meal_fee',
        'overtime_fee',
        'other_fee',
        'discount_amount',
        'total_amount',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'billing_month' => 'integer',
            'billing_year' => 'integer',
            'package_type' => TpaPackageType::class,
            'attendance_days' => 'integer',
            'base_fee' => 'integer',
            'meal_fee' => 'integer',
            'overtime_fee' => 'integer',
            'other_fee' => 'integer',
            'discount_amount' => 'integer',
            'total_amount' => 'integer',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TpaEnrollment::class, 'tpa_enrollment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
