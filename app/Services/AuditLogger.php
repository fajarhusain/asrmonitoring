<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DailyCloseShift;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    public function log(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?int $reportId = null): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $subject ? class_basename($subject) : null,
            'auditable_id' => $subject?->getKey(),
            'daily_close_shift_id' => $reportId ?? ($subject instanceof DailyCloseShift ? $subject->id : $subject?->getAttribute('daily_close_shift_id')),
            'before' => $before,
            'after' => $after,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    /** Isi lengkap laporan untuk jejak audit dan salinan sebelum koreksi. */
    public function snapshot(DailyCloseShift $report): array
    {
        $report = $report->fresh(['payments', 'deposits', 'transfers', 'settlements', 'attachments']);
        $strip = fn ($rows) => $rows->map(fn ($r) => collect($r->toArray())->except(['id', 'daily_close_shift_id', 'created_at', 'updated_at', 'created_by', 'deleted_at', 'path'])->all())->values()->all();

        return [
            'status' => $report->status->value,
            'opened_at' => $report->opened_at?->format('Y-m-d H:i'),
            'closed_at' => $report->closed_at?->format('Y-m-d H:i'),
            'gross_total' => $report->gross_total,
            'difference_note' => $report->difference_note,
            'notes' => $report->notes,
            'payments' => $report->payments->mapWithKeys(fn ($p) => [$p->method->value => $p->gross_amount])->all(),
            'deposits' => $strip($report->deposits),
            'transfers' => $strip($report->transfers),
            'settlements' => $strip($report->settlements),
            'attachments' => $strip($report->attachments),
        ];
    }
}
