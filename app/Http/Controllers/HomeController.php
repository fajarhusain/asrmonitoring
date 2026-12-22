<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\DailyCloseShift;
use App\Models\Kecamatan;
use App\Models\Kdmp;
use App\Services\DashboardService;
use App\Services\ShiftCalendar;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        return redirect()->route($request->user()->isAsr() ? 'dashboard' : 'manager.home');
    }

    public function dashboard(Request $request, DashboardService $dashboard)
    {
        $f = ReportFilter::fromRequest($request, $request->user());
        $user = $request->user();
        $region = preg_replace('/^ASR\s+/iu', '', $user->name);
        $title = $user->role === Role::AsrArea && $region !== '' ? 'Keuangan KDMP Pati '.$region : 'Keuangan KDMP Kabupaten Pati';

        return Inertia::render('Asr/Dashboard', ['title' => $title, 'filters' => $f->toArray(), 'options' => self::filterOptions($user), ...$dashboard->data($f)]);
    }

    public function manager(Request $request, ShiftCalendar $calendar, DashboardService $dashboard)
    {
        $user = $request->user();
        abort_unless($user->kdmp_id, 403, 'Akun ini belum dihubungkan ke KDMP.');
        $f = new ReportFilter(today()->subDays(13)->format('Y-m-d'), today()->format('Y-m-d'), kdmpId: $user->kdmp_id);
        $ids = DailyCloseShift::where('kdmp_id', $user->kdmp_id)->whereDate('operational_date', '>=', $f->from)->get()
            ->keyBy(fn ($r) => $r->operational_date->format('Y-m-d').'|'.$r->shift_id);
        $slots = [];
        foreach ($calendar->slots($f) as $s) {
            $r = $ids[$s['date'].'|'.$s['shift']->id] ?? null;
            $slots[] = ['date' => $s['date'], 'shift' => $s['shift']->name, 'shift_id' => $s['shift']->id, 'state' => $s['state'], 'status' => $s['status'],
                'deadline' => $s['deadline']->format('Y-m-d H:i'), 'overdue' => $s['state'] === 'missing' && $s['deadline']->isPast(), 'report_id' => $r?->id];
        }

        return Inertia::render('Manager/Home', [
            'slots' => array_reverse($slots),
            'attention' => DailyCloseShift::with('shift')->where('kdmp_id', $user->kdmp_id)->whereIn('status', [ReportStatus::Revision->value, ReportStatus::Rejected->value])
                ->with(['verifications' => fn ($q) => $q->latest('id')])->orderByDesc('operational_date')->get()
                ->map(fn ($r) => ['id' => $r->id, 'date' => $r->operational_date->format('Y-m-d'), 'shift' => $r->shift->name, 'status' => $r->status->value, 'note' => $r->verifications->first()?->note]),
            'trend' => $dashboard->trend($f),
        ]);
    }

    public static function filterOptions(?\App\Models\User $user = null): array
    {
        return [
            'kecamatans' => Kecamatan::when($user?->isAsr() && $user->role !== Role::SuperAdmin, fn ($q) => $q->whereIn('id', $user->kecamatans()->select('kecamatans.id')))->orderBy('name')->get(['id', 'name']),
            'kdmps' => Kdmp::when($user?->isAsr() && $user->role !== Role::SuperAdmin, fn ($q) => $q->whereIn('kecamatan_id', $user->kecamatans()->select('kecamatans.id')))->orderBy('name')->get(['id', 'name', 'kecamatan_id']),
            'statuses' => ReportStatus::options(),
        ];
    }
}
