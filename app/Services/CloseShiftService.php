<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\ReconStatus;
use App\Enums\ReportStatus;
use App\Models\DailyCloseShift;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseShiftService
{
    public function __construct(
        private ReconciliationService $reconciliation,
        private DocumentChecklist $documents,
        private AuditLogger $audit,
        private Notifier $notifier,
    ) {}

    public function open(User $manager, string $date, int $shiftId): DailyCloseShift
    {
        $kdmp = $manager->kdmp;
        $shift = $kdmp->requiredShifts(Shift::where('is_active', true)->get())->firstWhere('id', $shiftId);
        $day = CarbonImmutable::parse($date);

        $error = match (true) {
            ! $kdmp->is_active => ['shift_id' => 'KDMP ini tidak aktif.'],
            ! $shift => ['shift_id' => 'Shift ini tidak berlaku untuk KDMP Anda.'],
            ! $shift->runsOn($day) => ['operational_date' => 'Shift ini tidak beroperasi pada hari tersebut.'],
            $day->lt($kdmp->reporting_since) => ['operational_date' => 'Tanggal ini sebelum KDMP mulai wajib lapor ('.$kdmp->reporting_since->format('d/m/Y').').'],
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages($error);
        }

        try {
            return DB::transaction(function () use ($manager, $shift, $date) {
                $report = DailyCloseShift::create([
                    'kdmp_id' => $manager->kdmp_id,
                    'operational_date' => $date,
                    'shift_id' => $shift->id,
                    'opened_at' => $shift->startsAt($date),
                    'status' => ReportStatus::Draft,
                    'created_by' => $manager->id,
                ]);
                foreach (PaymentMethod::cases() as $m) {
                    $report->payments()->create(['method' => $m, 'gross_amount' => 0]);
                }
                $this->reconciliation->recompute($report);
                $this->audit->log('laporan.dibuat', $report);

                return $report;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['shift_id' => 'Laporan untuk tanggal dan shift ini sudah ada. Buka dari Riwayat.']);
        }
    }

    public function save(DailyCloseShift $report, array $data, User $user): DailyCloseShift
    {
        return DB::transaction(function () use ($report, $data, $user) {
            $report = $this->lock($report, $data['lock_version']);
            $this->assert($report->status->editable(), 'Laporan dengan status "'.$report->status->label().'" tidak dapat diubah.');
            $before = $this->audit->snapshot($report);

            $report->fill([
                'opened_at' => $data['opened_at'] ?? null,
                'closed_at' => $data['closed_at'] ?? null,
                'gross_total' => $data['gross_total'],
                'difference_note' => $data['difference_note'] ?? null,
                'notes' => $data['notes'] ?? null,
                'lock_version' => $report->lock_version + 1,
            ])->save();

            foreach (PaymentMethod::cases() as $m) {
                $report->payments()->where('method', $m->value)->update([
                    'gross_amount' => $data['payments'][$m->value] ?? 0,
                    'description' => $m === PaymentMethod::Other ? ($data['other_description'] ?? null) : null,
                ]);
            }
            $report->deposits()->delete();
            $report->transfers()->delete();
            $report->settlements()->delete();
            $this->addMoneyRows($report, $data, $user);

            $this->reconciliation->recompute($report);
            $this->audit->log('laporan.disimpan', $report, $before, $this->audit->snapshot($report));

            return $report;
        });
    }

    /** Setoran, transfer, atau settlement yang baru terjadi setelah laporan dikirim. Hanya menambah, tidak mengubah. */
    public function addLate(DailyCloseShift $report, array $data, User $user): DailyCloseShift
    {
        return DB::transaction(function () use ($report, $data, $user) {
            $report = $this->lock($report);
            $this->assert($report->status === ReportStatus::Submitted, 'Pembayaran susulan hanya bisa ditambahkan saat laporan menunggu verifikasi.');
            $before = $this->audit->snapshot($report);
            $this->addMoneyRows($report, $data, $user);
            $report->increment('lock_version');
            $this->reconciliation->recompute($report);
            $this->audit->log('laporan.pembayaran_susulan', $report, $before, $this->audit->snapshot($report));

            return $report;
        });
    }

    public function submit(DailyCloseShift $report, int $lockVersion, User $user): DailyCloseShift
    {
        return DB::transaction(function () use ($report, $lockVersion, $user) {
            $report = $this->lock($report, $lockVersion);
            $this->assert($report->status->editable(), 'Laporan ini sudah dikirim.');
            $this->reconciliation->recompute($report);
            $report->load('attachments', 'kdmp', 'shift');

            $errors = [];
            if (! $report->opened_at || ! $report->closed_at) {
                $errors['closed_at'] = 'Waktu mulai dan waktu tutup shift wajib diisi.';
            }
            $recon = $report->reconciliation->keyBy(fn ($r) => $r->item->value);
            if ($report->paid(PaymentMethod::Other) > 0 && ! $report->payments->firstWhere('method', PaymentMethod::Other)->description) {
                $errors['other_description'] = 'Sebutkan metode pembayaran lain yang dipakai.';
            }
            if ($recon->contains(fn ($r) => $r->status === ReconStatus::Difference) && ! $report->difference_note) {
                $errors['difference_note'] = 'Ada selisih. Jelaskan penyebabnya di catatan selisih.';
            }
            if ($missing = $this->documents->missing($report)) {
                $errors['attachments'] = 'Bukti belum lengkap: '.implode(', ', $missing).'.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $from = $report->status->value;
            $report->update([
                'status' => ReportStatus::Submitted,
                'submitted_at' => now(),
                'submitted_by' => $user->id,
                'lock_version' => $report->lock_version + 1,
            ]);
            $this->audit->log('laporan.dikirim', $report, ['status' => $from], $this->audit->snapshot($report));
            $this->notifier->submitted($report, $this->documents->missing($report, forApproval: true));

            return $report;
        });
    }

    /** Mengunci baris laporan dan menolak perubahan yang didasarkan pada versi lama. */
    public function lock(DailyCloseShift $report, ?int $version = null): DailyCloseShift
    {
        $fresh = DailyCloseShift::whereKey($report->id)->lockForUpdate()->firstOrFail();
        $this->assert($version === null || $fresh->lock_version === $version, 'Laporan sudah berubah sejak halaman ini dibuka. Muat ulang lalu coba lagi.');

        return $fresh;
    }

    private function addMoneyRows(DailyCloseShift $report, array $data, User $user): void
    {
        foreach ($data['deposits'] ?? [] as $row) {
            $report->deposits()->create([...$row, 'created_by' => $user->id]);
        }
        foreach ($data['transfers'] ?? [] as $row) {
            $report->transfers()->create([...$row, 'created_by' => $user->id]);
        }
        foreach ($data['settlements'] ?? [] as $row) {
            $report->settlements()->create([...$row, 'net_amount' => $row['gross_amount'] - $row['fee_amount'], 'created_by' => $user->id]);
        }
    }

    private function assert(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['report' => $message]);
        }
    }
}
