<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TpaPackageType;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TpaEnrollment extends Model
{
    use BelongsToUnit, HasFactory, SoftDeletes;

    protected $fillable = [
        'unit_id',
        'student_id',
        'package_type',
        'package_name',
        'default_monthly_fee',
        'daily_rate',
        'joined_at',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'package_type' => TpaPackageType::class,
            'default_monthly_fee' => 'integer',
            'daily_rate' => 'integer',
            'joined_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function billings(): HasMany
    {
        return $this->hasMany(TpaBilling::class);
    }
}
