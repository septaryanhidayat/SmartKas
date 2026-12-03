<?php

declare(strict_types=1);

namespace App\Enums;

enum GeneralBillStatus: string
{
    case UNPAID = 'unpaid';
    case PARTIAL = 'partial';
    case PAID = 'paid';
    case VOID = 'void';

    public function label(): string
    {
        return match ($this) {
            self::UNPAID => 'Belum Lunas',
            self::PARTIAL => 'Cicilan',
            self::PAID => 'Lunas',
            self::VOID => 'Dibatalkan',
        };
    }
}
