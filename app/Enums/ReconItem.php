<?php

namespace App\Enums;

enum ReconItem: string
{
    use HasOptions;

    case Omzet = 'omzet';
    case CashDeposit = 'cash_deposit';
    case QrisSettlement = 'qris_settlement';
    case EdcSettlement = 'edc_settlement';
    case AgrinasTransfer = 'agrinas_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Omzet => 'Omzet vs rincian pembayaran',
            self::CashDeposit => 'Tunai vs setoran tunai',
            self::QrisSettlement => 'QRIS bruto vs settlement QRIS',
            self::EdcSettlement => 'EDC bruto vs settlement EDC',
            self::AgrinasTransfer => 'Kewajiban vs transfer Agrinas',
        };
    }
}
