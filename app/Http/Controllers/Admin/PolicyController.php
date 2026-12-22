<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\DailyCloseShift;
use App\Models\DocumentTemplate;
use App\Models\FinancialPolicy;
use App\Models\Kdmp;
use App\Services\AuditLogger;
use App\Services\ReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PolicyController extends Controller
{
    public function __construct(private ReconciliationService $reconciliation, private AuditLogger $audit) {}

    public function index()
    {
        return Inertia::render('Admin/Policies', [
            'policies' => FinancialPolicy::with('kdmp', 'creator')->orderByDesc('effective_from')->orderByDesc('id')->get()->map(fn ($p) => [
                'id' => $p->id, 'kind' => $p->kind->label(), 'kdmp' => $p->kdmp?->name, 'base' => $p->base?->label(), 'percent' => $p->percent, 'retained_amount' => $p->retained_amount,
                'due_days' => $p->due_days, 'tolerance' => $p->tolerance, 'from' => $p->effective_from->format('Y-m-d'), 'to' => $p->effective_to?->format('Y-m-d'), 'legal_basis' => $p->legal_basis, 'by' => $p->creator->name]),
            'kinds' => [PolicyKind::QrisSettlement->value => PolicyKind::QrisSettlement->label(), PolicyKind::EdcSettlement->value => PolicyKind::EdcSettlement->label()],
            'bases' => PolicyBase::options(), 'kdmps' => Kdmp::orderBy('name')->get(['id', 'name']),
            'differenceMinutesTemplate' => DocumentTemplate::where('key', 'difference_minutes')->first(['original_name', 'updated_at']),
            'maxKb' => \App\Services\AttachmentService::maxKb(),
        ]);
    }

    public function store(Request $request)
    {
        $obligation = false;
        $data = $request->validate([
            'kind' => ['required', Rule::in([PolicyKind::QrisSettlement->value, PolicyKind::EdcSettlement->value])],
            'kdmp_id' => ['nullable', 'exists:kdmps,id'],
            'base' => [Rule::requiredIf($obligation), 'nullable', Rule::enum(PolicyBase::class)],
            'percent' => [Rule::requiredIf($obligation), 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'retained_amount' => ['nullable', 'integer', 'min:0'],
            'due_days' => ['required', 'integer', 'min:0', 'max:60'],
            'tolerance' => ['required', 'integer', 'min:0'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'legal_basis' => ['nullable', 'string', 'max:200'],
        ], [], ['kind' => 'jenis kebijakan', 'base' => 'dasar perhitungan', 'percent' => 'persentase', 'due_days' => 'batas hari', 'tolerance' => 'toleransi', 'effective_from' => 'berlaku mulai', 'effective_to' => 'berlaku sampai']);
        if (! $obligation) {
            $data['base'] = $data['percent'] = null;
            $data['retained_amount'] = 0;
        }
        $data['retained_amount'] ??= 0;

        DB::transaction(function () use ($data, $request) {
            $p = FinancialPolicy::create([...$data, 'created_by' => $request->user()->id]);
            $this->audit->log('kebijakan.dibuat', $p, null, $data);
            $this->recompute($p);
        });

        return back()->with('success', 'Kebijakan tersimpan. Laporan yang belum terverifikasi dihitung ulang.');
    }

    /** Kebijakan tidak diedit; hanya diakhiri, supaya dasar perhitungan laporan lama tetap bisa ditelusuri. */
    public function end(Request $request, FinancialPolicy $policy)
    {
        $data = $request->validate(['effective_to' => ['required', 'date_format:Y-m-d']]);
        if ($data['effective_to'] < $policy->effective_from->format('Y-m-d')) {
            throw ValidationException::withMessages(['effective_to' => 'Tanggal akhir tidak boleh sebelum tanggal mulai berlaku.']);
        }
        DB::transaction(function () use ($policy, $data) {
            $before = ['effective_to' => $policy->effective_to?->format('Y-m-d')];
            $policy->update($data);
            $this->audit->log('kebijakan.diakhiri', $policy, $before, $data);
            $this->recompute($policy);
        });

        return back()->with('success', 'Masa berlaku kebijakan diperbarui.');
    }

    private function recompute(FinancialPolicy $p): void
    {
        // Laporan terverifikasi memakai kebijakan saat disetujui dan tidak ikut berubah.
        DailyCloseShift::whereIn('status', [ReportStatus::Draft->value, ReportStatus::Submitted->value, ReportStatus::Revision->value])
            ->whereDate('operational_date', '>=', $p->effective_from)
            ->when($p->kdmp_id, fn ($q) => $q->where('kdmp_id', $p->kdmp_id))
            ->chunkById(200, fn ($rows) => $rows->each(fn ($r) => $this->reconciliation->recompute($r)));
    }
}
