<?php

declare(strict_types=1);

namespace App\Enums;

enum CashTransferType: string
{
    case INTERNAL_TRANSFER = 'internal_transfer';
    case BANK_DEPOSIT = 'bank_deposit';
    case CASH_WITHDRAWAL = 'cash_withdrawal';
    case PETTY_CASH_TOPUP = 'petty_cash_topup';
    case UNIT_REMITTANCE = 'unit_remittance';

    public function label(): string
    {
        return match ($this) {
            self::INTERNAL_TRANSFER => 'Transfer Antar Rekening',
            self::BANK_DEPOSIT => 'Setoran Tunai ke Bank',
            self::CASH_WITHDRAWAL => 'Tarik Tunai dari Bank',
            self::PETTY_CASH_TOPUP => 'Pengisian Kas Kecil (Petty Cash)',
            self::UNIT_REMITTANCE => 'Setoran Unit / Dropping Dana Yayasan',
        };
    }
}
