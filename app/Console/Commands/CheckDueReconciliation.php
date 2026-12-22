<?php

namespace App\Console\Commands;

use App\Enums\ReportStatus;
use App\Models\DailyCloseShift;
use App\Services\DocumentChecklist;
use App\Services\Notifier;
use App\Services\ReconciliationService;
use Illuminate\Console\Command;

class CheckDueReconciliation extends Command
{
    protected $signature = 'close-shift:check-due';

    protected $description = 'Tandai setoran, transfer, dan settlement yang lewat tenggat, dan ingatkan bukti yang belum lengkap';

    public function handle(ReconciliationService $recon, Notifier $notifier, DocumentChecklist $documents): int
    {
        $overdue = $recon->markOverdue()->filter(fn ($r) => $r->report->status !== ReportStatus::Draft)->groupBy('daily_close_shift_id');
        foreach ($overdue as $rows) {
            $r = $rows->first()->report;
            $body = $r->label().'. Lewat tenggat: '.$rows->map(fn ($x) => $x->item->label())->implode('; ');
            $notifier->managers($r->kdmp_id, 'difference', 'Terdapat selisih transaksi', $body, $notifier->url($r));
            $notifier->asr('difference', 'Terdapat selisih transaksi', $body, $notifier->url($r), $r->kdmp->kecamatan_id);
        }

        $incomplete = 0;
        DailyCloseShift::with('kdmp', 'shift')->where('status', ReportStatus::Submitted->value)->whereDate('operational_date', '<', today())->chunkById(200, function ($reports) use ($documents, $notifier, &$incomplete) {
            foreach ($reports as $r) {
                if ($missing = $documents->missing($r, forApproval: true)) {
                    $incomplete += (int) $notifier->once("docs|$r->id|".today()->format('Y-m-d'), fn () => $notifier->managers($r->kdmp_id, 'documents', 'Bukti transaksi belum lengkap', $r->label().'. Belum ada: '.implode(', ', $missing), $notifier->url($r)));
                }
            }
        });
        $this->info($overdue->count()." laporan lewat tenggat, $incomplete laporan dengan bukti kurang.");

        return self::SUCCESS;
    }
}
