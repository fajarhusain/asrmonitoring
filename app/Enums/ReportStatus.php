<?php

namespace App\Enums;

enum ReportStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case Revision = 'revision';
    case Rejected = 'rejected';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Menunggu verifikasi',
            self::Revision => 'Perlu revisi',
            self::Rejected => 'Ditolak',
            self::Approved => 'Terverifikasi',
        };
    }

    /** Laporan yang dihitung dalam total keuangan bila pengguna tidak memilih status tertentu. */
    public static function counted(): array
    {
        return [self::Submitted->value, self::Approved->value];
    }

    /** Laporan yang dianggap sudah masuk (bukan draft). */
    public static function reported(): array
    {
        return [self::Submitted->value, self::Approved->value, self::Revision->value, self::Rejected->value];
    }

    public function editable(): bool
    {
        return in_array($this, [self::Draft, self::Revision], true);
    }
}
