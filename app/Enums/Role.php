<?php

namespace App\Enums;

enum Role: string
{
    use HasOptions;

    case SuperAdmin = 'superadmin';
    case AsrAdmin = 'asr_admin';
    case AsrVerifier = 'asr_verifikator';
    case AsrArea = 'asr_wilayah';
    case Manager = 'manajer_kdmp';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Superadmin',
            self::AsrAdmin => 'Admin ASR',
            self::AsrVerifier => 'Verifikator ASR',
            self::AsrArea => 'ASR Wilayah',
            self::Manager => 'Manajer KDMP',
        };
    }

    public function isAsr(): bool
    {
        return $this !== self::Manager;
    }
}
