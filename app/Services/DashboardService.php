<?php

namespace App\Services;

use App\Enums\ReconItem;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\Kdmp;
use App\Support\ReportFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(private ReportQuery $query, private ShiftCalendar $calendar) {}

    public function data(ReportFilter $f): array
    {
        return [
            'compliance' => $this->compliance($f),
            'statusCounts' => $this->query->scope(DB::table('daily_close_shifts as r'), $f)->where('r.status', '!=', 'draft')
                ->groupBy('r.status')->selectRaw('r.status, COUNT(*) AS n')->pluck('n', 'status')->map(fn ($n) => (int) $n),
            'totals' => $this->query->summary($f),
            'differences' => $this->differences($f),
            'trend' => $this->trend($f),
        ];
    }

    private function compliance(ReportFilter $f): array
    {
        $by = [];
        foreach ($this->calendar->slots($f) as $s) {
            $row = &$by[$s['kdmp']->id];
            $row ??= ['id' => $s['kdmp']->id, 'name' => $s['kdmp']->name, 'kecamatan' => $s['kdmp']->kecamatan->name, 'reported' => 0, 'missing' => 0, 'upcoming' => 0, 'last_missing' => null];
            $row[$s['state']]++;
            if ($s['state'] === 'missing') {
                $row['last_missing'] = ['date' => $s['date'], 'shift' => $s['shift']->name, 'draft' => $s['status'] === 'draft', 'overdue' => $s['deadline']->isPast()];
            }
            unset($row);
        }
        $kdmps = Kdmp::with(['kecamatan', 'users' => fn ($q) => $q->where('role', Role::Manager->value)->where('is_active', true)->select('id', 'kdmp_id', 'name', 'phone')])->where('is_active', true)
            ->when($f->kdmpId !== null, fn ($q) => $q->where('id', $f->kdmpId))
            ->when($f->kecamatanId !== null, fn ($q) => $q->where('kecamatan_id', $f->kecamatanId))
            ->when($f->allowedKecamatanIds !== null, fn ($q) => $q->whereIn('kecamatan_id', $f->allowedKecamatanIds))
            ->orderBy('kecamatan_id')->orderBy('name')->get();
        $c = $kdmps->map(function ($k) use ($by) {
            $row = $by[$k->id] ?? [
                'id' => $k->id, 'name' => $k->name, 'kecamatan' => $k->kecamatan->name,
                'reported' => 0, 'missing' => 0, 'upcoming' => 0, 'last_missing' => null,
            ];
            $row['managers'] = $k->users->map(fn ($u) => ['name' => $u->name, 'phone' => $u->phone])->values()->all();

            return $row;
        });
        $total = $c->count();

        return [
            'total' => $c->count(),
            'complete' => $c->filter(fn ($r) => $r['missing'] === 0 && $r['reported'] > 0)->count(),
            'missing' => $c->where('missing', '>', 0)->count(),
            'missingSlots' => $c->sum('missing'),
            'upcoming' => $total - $c->filter(fn ($r) => $r['missing'] > 0 || $r['reported'] > 0)->count(),
            'list' => $c->values(),
        ];
    }

    private function differences(ReportFilter $f): array
    {
        $rows = $this->query->scope(DB::table('daily_close_shifts as r'), $f)
            ->whereIn('r.status', $f->status ? [$f->status] : ReportStatus::counted())
            ->join('financial_reconciliation as fr', 'fr.daily_close_shift_id', '=', 'r.id')
            ->where('fr.status', '!=', 'match')
            ->groupBy('fr.item')
            ->selectRaw("fr.item,
                SUM(CASE WHEN fr.status = 'difference' THEN 1 ELSE 0 END) AS cases,
                SUM(CASE WHEN fr.status = 'difference' AND fr.difference < 0 THEN -fr.difference ELSE 0 END) AS short,
                SUM(CASE WHEN fr.status = 'difference' AND fr.difference > 0 THEN fr.difference ELSE 0 END) AS over_amount,
                SUM(CASE WHEN fr.status = 'waiting' THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN fr.status = 'no_policy' THEN 1 ELSE 0 END) AS no_policy")
            ->get()->keyBy('item');

        return array_map(function (ReconItem $i) use ($rows) {
            $out = ['item' => $i->value, 'label' => $i->label()];
            foreach (['cases', 'short', 'over_amount', 'waiting', 'no_policy'] as $c) {
                $out[$c] = (int) ($rows[$i->value]->$c ?? 0);
            }

            return $out;
        }, ReconItem::cases());
    }

    /** Harian minimal 30 hari, mingguan 12 minggu, bulanan 12 bulan, berakhir di tanggal akhir filter. */
    public function trend(ReportFilter $f): array
    {
        $end = CarbonImmutable::parse($f->to);
        $from = CarbonImmutable::parse($f->from);
        $start = $end->startOfMonth()->subMonths(11)->min($from);
        $days = $this->query->daily($f->with($start->format('Y-m-d'), $f->to));

        $build = function (CarbonImmutable $d, callable $next, callable $label) use ($days, $end) {
            $out = [];
            while ($d->lte($end)) {
                $stop = $next($d);
                $row = ['label' => $label($d), 'from' => $d->format('Y-m-d'), 'reports' => 0, 'total' => 0, 'cash' => 0, 'qris' => 0, 'edc' => 0, 'other' => 0];
                for ($x = $d; $x->lt($stop) && $x->lte($end); $x = $x->addDay()) {
                    if ($r = $days[$x->format('Y-m-d')] ?? null) {
                        foreach ($r as $key => $v) {
                            $row[$key] += $v;
                        }
                    }
                }
                $out[] = $row;
                $d = $stop;
            }

            return $out;
        };

        return [
            'daily' => $build($end->subDays(29)->min($from), fn ($d) => $d->addDay(), fn ($d) => $d->translatedFormat('j M Y')),
            'weekly' => $build($end->startOfWeek()->subWeeks(11)->min($from->startOfWeek()), fn ($d) => $d->addWeek(), fn ($d) => $d->translatedFormat('j M').' – '.$d->addDays(6)->translatedFormat('j M Y')),
            'monthly' => $build($start->startOfMonth(), fn ($d) => $d->addMonth(), fn ($d) => $d->translatedFormat('F Y')),
        ];
    }
}
