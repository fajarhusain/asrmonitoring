<?php

namespace App\Services;

use App\Models\DailyCloseShift;
use App\Models\Kdmp;
use App\Models\Shift;
use App\Support\ReportFilter;
use Carbon\CarbonImmutable;

/** Menyusun daftar shift yang seharusnya dilaporkan, lalu mencocokkannya dengan laporan yang masuk. */
class ShiftCalendar
{
    /**
     * Nilai state: reported (sudah masuk), missing (belum masuk), upcoming (shift belum selesai).
     *
     * @return iterable<array{kdmp:Kdmp,shift:Shift,date:string,state:string,status:?string,deadline:CarbonImmutable}>
     */
    public function slots(ReportFilter $f): iterable
    {
        $shifts = Shift::where('is_active', true)->orderBy('start_time')->get();
        $kdmps = Kdmp::with('shifts:id', 'kecamatan')->where('is_active', true)
            ->when($f->kdmpId !== null, fn ($q) => $q->whereKey($f->kdmpId))
            ->when($f->kecamatanId !== null, fn ($q) => $q->where('kecamatan_id', $f->kecamatanId))
            ->when($f->allowedKecamatanIds !== null, fn ($q) => $q->whereIn('kecamatan_id', $f->allowedKecamatanIds))
            ->orderBy('name')->get();
        $found = [];
        foreach (DailyCloseShift::query()->where('operational_date', '>=', $f->from)->where('operational_date', '<', $f->before())
            ->toBase()->get(['kdmp_id', 'operational_date', 'shift_id', 'status']) as $r) {
            $found[$r->kdmp_id.'|'.substr($r->operational_date, 0, 10).'|'.$r->shift_id] = $r->status;
        }
        $now = CarbonImmutable::now();
        $days = [];
        for ($d = CarbonImmutable::parse($f->from), $last = CarbonImmutable::parse($f->to)->min($now); $d->lte($last); $d = $d->addDay()) {
            $date = $d->format('Y-m-d');
            foreach ($shifts as $s) {
                if ($s->runsOn($d)) {
                    $days[$date][$s->id] = [$s, $s->endsAt($date)->lte($now), $s->deadlineAt($date)];
                }
            }
        }
        $required = $kdmps->mapWithKeys(fn ($k) => [$k->id => $k->requiredShifts($shifts)->pluck('id')->flip()]);
        $since = $kdmps->mapWithKeys(fn ($k) => [$k->id => $k->reporting_since->format('Y-m-d')])->all();
        foreach ($days as $date => $list) {
            foreach ($kdmps as $k) {
                if ($date < $since[$k->id]) {
                    continue;
                }
                foreach ($list as $id => [$shift, $ended, $deadline]) {
                    if (! isset($required[$k->id][$id])) {
                        continue;
                    }
                    $status = $found["{$k->id}|$date|$id"] ?? null;
                    $state = $status && $status !== 'draft' ? 'reported' : ($ended ? 'missing' : 'upcoming');
                    yield compact('shift', 'date', 'state', 'status', 'deadline') + ['kdmp' => $k];
                }
            }
        }
    }
}
