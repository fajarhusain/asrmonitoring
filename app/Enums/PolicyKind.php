<?php

namespace App\Enums;

enum PolicyKind: string
{
    use HasOptions;

    case CashDeposit = 'cash_deposit';
    case AgrinasTransfer = 'agrinas_transfer';
    case QrisSettlement = 'qris_settlement';
    case EdcSettlement = 'edc_settlement';

    public function label(): string
    {
        return match ($this) {
            self::CashDeposit => 'Setoran tunai',
            self::AgrinasTransfer => 'Transfer ke Agrinas',
            self::QrisSettlement => 'Batas settlement QRIS',
            self::EdcSettlement => 'Batas settlement EDC',
        };
    }
}
