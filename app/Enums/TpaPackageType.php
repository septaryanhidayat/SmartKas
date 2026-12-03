<?php

declare(strict_types=1);

namespace App\Enums;

enum TpaPackageType: string
{
    case FULL_DAY = 'full_day';
    case HALF_DAY = 'half_day';
    case DAILY = 'daily';
    case CUSTOM = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::FULL_DAY => 'Full Day',
            self::HALF_DAY => 'Half Day (Setengah Hari)',
            self::DAILY => 'Harian / Insidentil',
            self::CUSTOM => 'Fleksibel / Khusus',
        };
    }
}
