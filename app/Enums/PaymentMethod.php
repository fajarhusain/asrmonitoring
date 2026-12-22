<?php

namespace App\Enums;

enum PaymentMethod: string
{
    use HasOptions;

    case Cash = 'cash';
    case Qris = 'qris';
    case Edc = 'edc';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tunai',
            self::Qris => 'QRIS',
            self::Edc => 'EDC',
            self::Other => 'Metode lain',
        };
    }
}
