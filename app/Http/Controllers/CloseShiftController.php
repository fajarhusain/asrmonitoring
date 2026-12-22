<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentType;
use App\Enums\ReportStatus;
use App\Http\Requests\LatePaymentRequest;
use App\Http\Requests\SaveCloseShiftRequest;
use App\Models\AgrinasTransfer;
use App\Models\AuditLog;
use App\Models\CloseShiftAttachment;
use App\Models\DailyCloseShift;
use App\Models\DocumentTemplate;
use App\Models\Shift;
use App\Services\AttachmentService;
use App\Services\CloseShiftService;
use App\Services\DocumentChecklist;
use App\Services\ReportExporter;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CloseShiftController extends Controller
{
    public function __construct(private CloseShiftService $service) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $f = ReportFilter::fromRequest($request, $user, today()->subDays(29)->format('Y-m-d'));
        $reports = DailyCloseShift::visibleTo($user)->with('kdmp.kecamatan', 'shift', 'reconciliation')
            ->whereDate('operational_date', '>=', $f->from)->whereDate('operational_date', '<=', $f->to)
            ->when($f->kdmpId !== null, fn ($q) => $q->where('kdmp_id', $f->kdmpId))
            ->when($f->kecamatanId !== null, fn ($q) => $q->whereRelation('kdmp', 'kecamatan_id', $f->kecamatanId))
            ->when($f->status, fn ($q) => $q->where('status', $f->status))
            ->withExists(['corrections as correction_pending' => fn ($q) => $q->where('status', 'pending')])
            ->orderByDesc('operational_date')->orderBy('kdmp_id')->orderBy('shift_id')->paginate(25)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id, 'date' => $r->operational_date->format('Y-m-d'), 'shift' => $r->shift->name, 'kdmp' => $r->kdmp->name, 'kecamatan' => $r->kdmp->kecamatan->name,
                'gross_total' => $r->gross_total, 'status' => $r->status->value, 'submitted_at' => $r->submitted_at?->format('Y-m-d H:i'),
                'differences' => $r->reconciliation->where('status.value', 'difference')->count(), 'correction' => (bool) $r->correction_pending,
            ]);

        return Inertia::render('Reports/Index', ['filters' => $f->toArray(), 'reports' => $reports, 'options' => $user->isAsr() ? HomeController::filterOptions($user) : ['statuses' => ReportStatus::options()]]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', DailyCloseShift::class);
        $q = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'shift_id' => ['nullable', 'integer']]);
        if (isset($q['date'], $q['shift_id']) && $existing = DailyCloseShift::where('kdmp_id', $request->user()->kdmp_id)->whereDate('operational_date', $q['date'])->where('shift_id', $q['shift_id'])->first()) {
            return redirect()->route('reports.edit', $existing);
        }

        return Inertia::render('Manager/Create', [
            'shifts' => $request->user()->kdmp->requiredShifts(Shift::where('is_active', true)->orderBy('start_time')->get())
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'hours' => substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5)])->values(),
            'date' => $request->query('date', today()->format('Y-m-d')),
            'shift_id' => $request->integer('shift_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', DailyCloseShift::class);
        $data = $request->validate(['operational_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'shift_id' => ['required', 'integer']]);

        return redirect()->route('reports.edit', $this->service->open($request->user(), $data['operational_date'], $data['shift_id']));
    }

    public function edit(Request $request, DailyCloseShift $report, DocumentChecklist $documents)
    {
        if ($request->user()->cannot('update', $report)) {
            $this->authorize('view', $report);

            return redirect()->route('reports.show', $report);
        }

        return Inertia::render('Manager/Edit', ['report' => $this->present($report, $documents), 'maxKb' => AttachmentService::maxKb(),
            'hasDifferenceMinutesTemplate' => DocumentTemplate::where('key', 'difference_minutes')->exists()]);
    }

    public function update(SaveCloseShiftRequest $request, DailyCloseShift $report)
    {
        $this->service->save($report, $request->validated(), $request->user());

        return back()->with('success', 'Draft tersimpan.');
    }

    public function submit(Request $request, DailyCloseShift $report)
    {
        $this->authorize('update', $report);
        $data = $request->validate(['lock_version' => ['required', 'integer']]);
        $this->service->submit($report, $data['lock_version'], $request->user());

        return redirect()->route('reports.show', $report)->with('success', 'Laporan dikirim ke ASR.');
    }

    public function late(LatePaymentRequest $request, DailyCloseShift $report)
    {
        $this->service->addLate($report, $request->validated(), $request->user());

        return back()->with('success', 'Pembayaran susulan ditambahkan.');
    }

    public function show(Request $request, DailyCloseShift $report, DocumentChecklist $documents)
    {
        $this->authorize('view', $report);
        $u = $request->user();
        $label = fn ($r) => ['id' => $r->id, 'label' => $r->label()];

        return Inertia::render('Reports/Show', [
            'report' => $this->present($report, $documents),
            'maxKb' => AttachmentService::maxKb(),
            'hasDifferenceMinutesTemplate' => DocumentTemplate::where('key', 'difference_minutes')->exists(),
            'can' => ['edit' => $u->can('update', $report), 'late' => $u->can('addLate', $report), 'correct' => $u->can('requestCorrection', $report), 'verify' => $u->can('verify', $report), 'decideCorrection' => $u->isAsr()],
            // Hanya untuk pemeriksa ASR: referensi transfer atau berkas yang sama dipakai di laporan lain.
            'reuse' => $u->isAsr() ? [
                'references' => AgrinasTransfer::whereIn('reference', $report->transfers->pluck('reference'))->where('daily_close_shift_id', '!=', $report->id)->with('report.kdmp', 'report.shift')->get()->map(fn ($t) => ['reference' => $t->reference, ...$label($t->report)]),
                'files' => CloseShiftAttachment::whereIn('sha256', $report->attachments->pluck('sha256'))->where('daily_close_shift_id', '!=', $report->id)->with('report.kdmp', 'report.shift')->get()->map(fn ($a) => ['name' => $a->original_name, ...$label($a->report)]),
            ] : null,
            'history' => AuditLog::with('user')->where('daily_close_shift_id', $report->id)->orderByDesc('id')->limit(100)->get()
                ->map(fn ($a) => ['id' => $a->id, 'at' => $a->created_at->format('Y-m-d H:i'), 'user' => $a->user?->name ?? 'Sistem', 'action' => $a->action]),
        ]);
    }

    public function pdf(DailyCloseShift $report, ReportExporter $exporter)
    {
        $this->authorize('view', $report);
        $report->load('kdmp.kecamatan', 'shift', 'payments', 'deposits', 'transfers', 'settlements', 'attachments', 'reconciliation', 'verifications.verifier', 'submitter', 'verifier');
        $disk = Storage::disk(config('closeshift.attachment_disk'));
        $attachmentImages = [];
        foreach ($report->attachments as $attachment) {
            if (! in_array($attachment->mime, ['image/jpeg', 'image/png'], true) || ! $disk->exists($attachment->path)) {
                continue;
            }
            $attachmentImages[$attachment->id] = 'data:'.$attachment->mime.';base64,'.base64_encode($disk->get($attachment->path));
        }

        return $exporter->render('pdf.report', ['r' => $report, 'attachmentImages' => $attachmentImages], 'close-shift-'.$report->kdmp->code.'-'.$report->operational_date->format('Ymd').'-'.$report->id);
    }

    private function present(DailyCloseShift $r, DocumentChecklist $documents): array
    {
        $r->load('kdmp.kecamatan', 'shift', 'payments', 'deposits', 'transfers', 'settlements', 'attachments.uploader', 'reconciliation.policy', 'verifications.verifier', 'corrections.requester', 'corrections.decider', 'submitter', 'verifier', 'normalizer');
        $dt = fn ($d) => $d?->format('Y-m-d\TH:i');
        $required = $documents->required($r);

        return [
            'id' => $r->id, 'lock_version' => $r->lock_version, 'status' => $r->status->value,
            'kdmp' => $r->kdmp->name, 'kdmp_code' => $r->kdmp->code, 'kecamatan' => $r->kdmp->kecamatan->name,
            'date' => $r->operational_date->format('Y-m-d'), 'shift' => $r->shift->name,
            'opened_at' => $dt($r->opened_at), 'closed_at' => $dt($r->closed_at),
            'gross_total' => $r->gross_total,
            'payments' => $r->payments->mapWithKeys(fn ($p) => [$p->method->value => $p->gross_amount]),
            'other_description' => $r->payments->firstWhere('method.value', 'other')?->description,
            'difference_note' => $r->difference_note, 'notes' => $r->notes,
            'normalization' => $r->normalized_at ? ['before' => $r->normalization_before, 'note' => $r->normalization_note, 'by' => $r->normalizer?->name, 'at' => $dt($r->normalized_at)] : null,
            'deposits' => $r->deposits->map(fn ($d) => ['amount' => $d->amount, 'deposited_at' => $dt($d->deposited_at), 'destination' => $d->destination, 'reference' => $d->reference]),
            'transfers' => $r->transfers->map(fn ($d) => ['amount' => $d->amount, 'destination' => $d->destination, 'reference' => $d->reference, 'transferred_at' => $dt($d->transferred_at)]),
            'settlements' => $r->settlements->map(fn ($d) => ['channel' => $d->channel, 'gross_amount' => $d->gross_amount, 'fee_amount' => $d->fee_amount, 'net_amount' => $d->net_amount, 'settled_on' => $d->settled_on->format('Y-m-d'), 'reference' => $d->reference]),
            'documents' => array_map(fn ($t) => ['type' => $t->value, 'label' => $t->label(), 'required' => array_key_exists($t->value, $required), 'atSubmit' => $required[$t->value] ?? false,
                'files' => $r->attachments->where('type', $t)->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'description' => $a->description, 'size' => $a->size, 'mime' => $a->mime, 'by' => $a->uploader->name, 'at' => $a->created_at->format('Y-m-d H:i')])->values()], AttachmentType::cases()),
            'reconciliation' => $r->reconciliation->map(fn ($c) => ['item' => $c->item->value, 'label' => $c->item->label(), 'basis' => $c->basis_amount, 'expected' => $c->expected_amount, 'actual' => $c->actual_amount, 'fee' => $c->fee_amount,
                'difference' => $c->difference, 'due_on' => $c->due_on?->format('Y-m-d'), 'status' => $c->status->value, 'statusLabel' => $c->status->label(),
                'policy' => $c->policy?->base ? rtrim(rtrim($c->policy->percent, '0'), '.').'% dari '.mb_strtolower($c->policy->base->label()) : null]),
            'verifications' => $r->verifications->sortByDesc('id')->map(fn ($v) => ['id' => $v->id, 'decision' => $v->decision, 'note' => $v->note, 'by' => $v->verifier->name, 'at' => $v->verified_at->format('Y-m-d H:i')])->values(),
            'corrections' => $r->corrections->sortByDesc('id')->map(fn ($c) => ['id' => $c->id, 'reason' => $c->reason, 'status' => $c->status, 'by' => $c->requester->name, 'at' => $c->created_at->format('Y-m-d H:i'), 'decider' => $c->decider?->name, 'decided_at' => $c->decided_at?->format('Y-m-d H:i'), 'decision_note' => $c->decision_note, 'before_total' => $c->snapshot['gross_total'] ?? null])->values(),
            'submitted' => $r->submitted_at ? ['by' => $r->submitter->name, 'at' => $r->submitted_at->format('Y-m-d H:i')] : null,
        ];
    }
}
