<?php

namespace App\Enums;

enum ReconStatus: string
{
    use HasOptions;

    case Match = 'match';
    case Waiting = 'waiting';
    case Difference = 'difference';
    case NoPolicy = 'no_policy';

    public function label(): string
    {
        return match ($this) {
            self::Match => 'Sesuai',
            self::Waiting => 'Belum jatuh tempo',
            self::Difference => 'Selisih',
            self::NoPolicy => 'Kebijakan belum diatur',
        };
    }
}
