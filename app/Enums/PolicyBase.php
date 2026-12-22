<?php

namespace App\Enums;

enum PolicyBase: string
{
    use HasOptions;

    case GrossTotal = 'gross_total';
    case Cash = 'cash';
    case NonCash = 'non_cash';
    case NetReceipts = 'net_receipts';

    public function label(): string
    {
        return match ($this) {
            self::GrossTotal => 'Total omzet bruto',
            self::Cash => 'Penerimaan tunai',
            self::NonCash => 'QRIS + EDC bruto',
            self::NetReceipts => 'Tunai + lainnya + settlement bersih',
        };
    }
}
