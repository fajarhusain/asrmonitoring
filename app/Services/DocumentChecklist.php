<?php

namespace App\Services;

use App\Enums\AttachmentType as T;
use App\Enums\PaymentMethod;
use App\Models\DailyCloseShift;

/** Menentukan bukti yang wajib ada sesuai transaksi yang dilaporkan. */
class DocumentChecklist
{
    /** @return array<string,bool> jenis bukti => wajib saat mengirim (true) atau baru wajib saat disetujui (false) */
    public function required(DailyCloseShift $r): array
    {
        $need = [T::PosClose->value => true];
        if ($r->paid(PaymentMethod::Qris) > 0) {
            $need[T::QrisProof->value] = true;
            // Settlement sering baru cair esok hari, jadi laporan boleh dikirim lebih dulu.
            $need[T::QrisSettlement->value] = $r->settlements->where('channel', 'qris')->isNotEmpty();
        }
        if ($r->paid(PaymentMethod::Edc) > 0) {
            $need[T::EdcSettlement->value] = $r->settlements->where('channel', 'edc')->isNotEmpty();
        }
        if ($r->deposits->isNotEmpty()) {
            $need[T::CashDeposit->value] = true;
        }
        if ($r->transfers->isNotEmpty()) {
            $need[T::AgrinasTransfer->value] = true;
        }
        $r->loadMissing('reconciliation');
        if ($r->reconciliation->contains(fn ($row) => $row->status->value === 'difference')) {
            $need[T::DifferenceMinutes->value] = true;
        }

        return $need;
    }

    /** @return list<string> label bukti yang belum diunggah */
    public function missing(DailyCloseShift $r, bool $forApproval = false): array
    {
        $r->loadMissing(['payments', 'settlements', 'deposits', 'transfers', 'attachments', 'reconciliation']);
        if ($r->reconciliation->contains(fn ($row) => $row->status->value === 'difference') || trim((string) $r->difference_note) !== '') {
            $need[T::DifferenceMinutes->value] = true;
        }
        $have = $r->attachments->map(fn ($a) => $a->type->value)->unique();

        return collect($this->required($r))
            ->filter(fn ($atSubmit, $type) => ($atSubmit || $forApproval) && ! $have->contains($type))
            ->keys()->map(fn ($t) => T::from($t)->label())->values()->all();
    }
}
