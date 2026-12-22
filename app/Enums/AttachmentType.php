<?php

namespace App\Enums;

enum AttachmentType: string
{
    use HasOptions;

    case QrisProof = 'qris_proof';
    case QrisSettlement = 'qris_settlement';
    case EdcSettlement = 'edc_settlement';
    case CashDeposit = 'cash_deposit';
    case AgrinasTransfer = 'agrinas_transfer';
    case PosClose = 'pos_close';
    case SupportingEvidence = 'supporting_evidence';
    case DifferenceMinutes = 'difference_minutes';

    public function label(): string
    {
        return match ($this) {
            self::QrisProof => 'Bukti QRIS',
            self::QrisSettlement => 'Bukti settlement QRIS',
            self::EdcSettlement => 'Bukti settlement EDC',
            self::CashDeposit => 'Bukti setor tunai',
            self::AgrinasTransfer => 'Bukti transfer omzet ke Agrinas',
            self::PosClose => 'Bukti close shift POS/kasir',
            self::SupportingEvidence => 'Bukti pendukung (opsional)',
            self::DifferenceMinutes => 'Berita acara selisih',
        };
    }
}
