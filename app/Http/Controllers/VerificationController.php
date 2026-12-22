<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Models\CloseShiftCorrection;
use App\Models\DailyCloseShift;
use App\Services\VerificationService;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function __construct(private VerificationService $service) {}

    public function store(Request $request, DailyCloseShift $report)
    {
        $this->authorize('verify', $report);
        $d = $request->validate(['decision' => ['required', 'in:approved,rejected,revision'], 'note' => ['required', 'string', 'min:3', 'max:2000'], 'lock_version' => ['required', 'integer']],
            ['note.required' => 'Catatan pemeriksaan wajib diisi.']);
        $this->service->decide($report, ReportStatus::from($d['decision']), $d['note'], $d['lock_version'], $request->user());

        return back()->with('success', 'Keputusan tersimpan.');
    }

    public function normalize(Request $request, DailyCloseShift $report)
    {
        $this->authorize('verify', $report);
        $d = $request->validate([
            'gross_total' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'payments' => ['required', 'array:cash,qris,edc,other'],
            'payments.cash' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'payments.qris' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'payments.edc' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'payments.other' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'normalization_note' => ['required', 'string', 'min:10', 'max:2000'],
            'lock_version' => ['required', 'integer'],
        ], ['normalization_note.required' => 'Catatan dasar koreksi wajib diisi.', 'normalization_note.min' => 'Jelaskan dasar koreksi minimal 10 karakter.']);
        $this->service->normalize($report, $d, $request->user());

        return back()->with('success', 'Angka laporan dinormalisasi. Nilai awal dan koreksi tercatat untuk berita acara.');
    }

    public function requestCorrection(Request $request, DailyCloseShift $report)
    {
        $this->authorize('requestCorrection', $report);
        $d = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']], ['reason.required' => 'Alasan koreksi wajib diisi.', 'reason.min' => 'Jelaskan alasan koreksi lebih lengkap.']);
        $this->service->requestCorrection($report, $d['reason'], $request->user());

        return back()->with('success', 'Permintaan koreksi dikirim ke ASR.');
    }

    public function decideCorrection(Request $request, CloseShiftCorrection $correction)
    {
        abort_unless($request->user()->canAccessKecamatan($correction->report->kdmp?->kecamatan_id), 403);
        $d = $request->validate(['approve' => ['required', 'boolean'], 'decision_note' => ['required', 'string', 'min:3', 'max:2000']], ['decision_note.required' => 'Catatan keputusan wajib diisi.']);
        $this->service->decideCorrection($correction, (bool) $d['approve'], $d['decision_note'], $request->user());

        return back()->with('success', 'Keputusan koreksi tersimpan.');
    }
}
