<?php

namespace App\Console\Commands;

use App\Services\Notifier;
use App\Services\ShiftCalendar;
use App\Support\ReportFilter;
use Illuminate\Console\Command;

class RemindCloseShift extends Command
{
    protected $signature = 'close-shift:remind';

    protected $description = 'Kirim pengingat close shift dan pemberitahuan laporan yang belum dikirim';

    public function handle(ShiftCalendar $calendar, Notifier $notifier): int
    {
        $sent = 0;
        $lead = config('closeshift.remind_before_minutes');
        foreach ($calendar->slots(new ReportFilter(today()->subDays(2)->format('Y-m-d'), today()->format('Y-m-d'))) as $s) {
            if ($s['state'] === 'reported') {
                continue;
            }
            [$k, $shift, $date] = [$s['kdmp'], $s['shift'], $s['date']];
            $label = date('d/m/Y', strtotime($date)).', '.$shift->name;
            $url = route('reports.create', ['date' => $date, 'shift_id' => $shift->id], false);
            if (now()->gte($s['deadline'])) {
                $sent += (int) $notifier->once("late|$k->id|$date|$shift->id", fn () => $notifier->managers($k->id, 'late', 'Laporan belum dikirim', "$label melewati batas lapor {$s['deadline']->format('d/m/Y H:i')}.", $url));
            } elseif (now()->gte($shift->endsAt($date)->subMinutes($lead))) {
                $sent += (int) $notifier->once("remind|$k->id|$date|$shift->id", fn () => $notifier->managers($k->id, 'reminder', 'Pengingat close shift', "$label. Kirim laporan paling lambat {$s['deadline']->format('d/m/Y H:i')}.", $url));
            }
        }
        $this->info("$sent pengingat dikirim.");

        return self::SUCCESS;
    }
}
