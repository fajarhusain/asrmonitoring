<?php

namespace App\Services;

use App\Enums\ReconStatus;
use App\Enums\ReportStatus;
use App\Enums\PaymentMethod;
use App\Models\CloseShiftCorrection;
use App\Models\DailyCloseShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationService
{
    public function __construct(
        private CloseShiftService $reports,
        private ReconciliationService $reconciliation,
        private DocumentChecklist $documents,
        private AuditLogger $audit,
        private Notifier $notifier,
    ) {}

    public function normalize(DailyCloseShift $report, array $data, User $verifier): void
    {
        DB::transaction(function () use ($report, $data, $verifier) {
            $report = $this->reports->lock($report, $data['lock_version']);
            if ($report->status !== ReportStatus::Submitted) {
                $this->fail('normalization', 'Angka hanya bisa dinormalisasi saat laporan menunggu verifikasi.');
            }
            $this->reconciliation->recompute($report);
            if (! $report->reconciliation->contains(fn ($row) => $row->status === ReconStatus::Difference)) {
                $this->fail('normalization', 'Laporan ini tidak memiliki selisih yang perlu dinormalisasi.');
            }

            $report->load('payments');
            $before = $report->normalization_before ?? [
                'gross_total' => $report->gross_total,
                'payments' => $report->payments->mapWithKeys(fn ($p) => [$p->method->value => $p->gross_amount])->all(),
            ];
            $report->update([
                'gross_total' => $data['gross_total'],
                'normalization_before' => $before,
                'normalization_note' => $data['normalization_note'],
                'normalized_by' => $verifier->id,
                'normalized_at' => now(),
                'lock_version' => $report->lock_version + 1,
            ]);
            foreach (PaymentMethod::cases() as $method) {
                $report->payments()->where('method', $method->value)->update(['gross_amount' => $data['payments'][$method->value]]);
            }

            $this->reconciliation->recompute($report);
            $this->audit->log('laporan.angka_dinormalisasi', $report, $before, [
                'gross_total' => $data['gross_total'], 'payments' => $data['payments'], 'catatan' => $data['normalization_note'],
            ]);
        });
    }

    public function decide(DailyCloseShift $report, ReportStatus $decision, string $note, int $lockVersion, User $verifier): void
    {
        DB::transaction(function () use ($report, $decision, $note, $lockVersion, $verifier) {
            $report = $this->reports->lock($report, $lockVersion);

            $allowed = match ($report->status) {
                ReportStatus::Submitted => [ReportStatus::Approved, ReportStatus::Rejected, ReportStatus::Revision],
                ReportStatus::Rejected => [ReportStatus::Revision], // membuka kembali laporan yang ditolak
                default => [],
            };
            if (! in_array($decision, $allowed, true)) {
                $this->fail('decision', 'Keputusan ini tidak berlaku untuk laporan berstatus "'.$report->status->label().'".');
            }

            if ($decision === ReportStatus::Approved) {
                $this->reconciliation->recompute($report);
                $report->load('attachments');
                if ($missing = $this->documents->missing($report, forApproval: true)) {
                    $this->fail('decision', 'Belum bisa disetujui. Bukti belum ada: '.implode(', ', $missing).'.');
                }
                if ($report->reconciliation->contains(fn ($r) => $r->status === ReconStatus::Waiting)) {
                    $this->fail('decision', 'Belum bisa disetujui. Masih ada setoran, transfer, atau settlement yang belum masuk.');
                }
            }

            $from = $report->status->value;
            $report->verifications()->create([
                'decision' => $decision->value,
                'note' => $note,
                'verified_by' => $verifier->id,
                'verified_at' => now(),
                'report_version' => $report->lock_version,
            ]);
            $approved = $decision === ReportStatus::Approved;
            $report->update([
                'status' => $decision,
                'verified_by' => $approved ? $verifier->id : null,
                'verified_at' => $approved ? now() : null,
                'lock_version' => $report->lock_version + 1,
            ]);
            $this->audit->log('verifikasi.'.$decision->value, $report, ['status' => $from], ['status' => $decision->value, 'catatan' => $note]);

            [$kind, $title] = match ($decision) {
                ReportStatus::Approved => ['approved', 'Laporan disetujui ASR'],
                ReportStatus::Rejected => ['rejected', 'Laporan ditolak ASR'],
                default => ['revision', 'Laporan perlu revisi'],
            };
            $this->notifier->managers($report->kdmp_id, $kind, $title, $report->label().'. Catatan: '.$note, $this->notifier->url($report));
        });
    }

    public function requestCorrection(DailyCloseShift $report, string $reason, User $manager): void
    {
        DB::transaction(function () use ($report, $reason, $manager) {
            $report = $this->reports->lock($report);
            if ($report->status !== ReportStatus::Approved) {
                $this->fail('reason', 'Koreksi hanya untuk laporan yang sudah terverifikasi.');
            }
            if ($report->corrections()->where('status', 'pending')->exists()) {
                $this->fail('reason', 'Masih ada permintaan koreksi yang menunggu keputusan ASR.');
            }
            $c = $report->corrections()->create(['reason' => $reason, 'snapshot' => $this->audit->snapshot($report), 'requested_by' => $manager->id]);
            $this->audit->log('koreksi.diajukan', $c, null, ['alasan' => $reason]);
            $this->notifier->asr('correction', 'Permintaan koreksi laporan', $report->label().'. Alasan: '.$reason, $this->notifier->url($report), $report->kdmp->kecamatan_id);
        });
    }

    /** Bila disetujui, laporan dibuka kembali sebagai revisi dan harus diverifikasi ulang. */
    public function decideCorrection(CloseShiftCorrection $correction, bool $approve, string $note, User $verifier): void
    {
        DB::transaction(function () use ($correction, $approve, $note, $verifier) {
            $report = $this->reports->lock($correction->report);
            $correction = CloseShiftCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($correction->status !== 'pending') {
                $this->fail('decision_note', 'Permintaan koreksi ini sudah diputuskan.');
            }
            $correction->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $verifier->id, 'decided_at' => now(), 'decision_note' => $note]);
            if ($approve) {
                $report->update(['status' => ReportStatus::Revision, 'verified_by' => null, 'verified_at' => null, 'lock_version' => $report->lock_version + 1]);
            }
            $this->audit->log($approve ? 'koreksi.disetujui' : 'koreksi.ditolak', $correction, null, ['catatan' => $note]);
            $this->notifier->managers($report->kdmp_id, $approve ? 'revision' : 'correction', $approve ? 'Koreksi disetujui, silakan perbaiki laporan' : 'Permintaan koreksi ditolak', $report->label().'. Catatan: '.$note, $this->notifier->url($report));
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
