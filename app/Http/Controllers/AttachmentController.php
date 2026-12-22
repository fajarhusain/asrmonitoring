<?php

namespace App\Http\Controllers;

use App\Enums\AttachmentType;
use App\Models\CloseShiftAttachment;
use App\Models\DailyCloseShift;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;

class AttachmentController extends Controller
{
    public function __construct(private AttachmentService $service) {}

    public function store(Request $request, DailyCloseShift $report)
    {
        $this->authorize('attach', $report);
        $max = AttachmentService::maxKb();
        $data = $request->validate([
            'type' => ['required', Rule::enum(AttachmentType::class)],
            'description' => [Rule::requiredIf(fn () => $request->input('type') === AttachmentType::SupportingEvidence->value), 'nullable', 'string', 'min:5', 'max:1000'],
        ], ['description.required' => 'Keterangan bukti pendukung wajib diisi.', 'description.min' => 'Keterangan minimal 5 karakter.']);
        $extensions = $data['type'] === AttachmentType::DifferenceMinutes->value ? 'pdf,doc,docx' : 'jpg,jpeg,png,pdf';
        $typesMessage = $data['type'] === AttachmentType::DifferenceMinutes->value ? 'Berita acara harus PDF, DOC, atau DOCX.' : 'Berkas harus JPG, JPEG, PNG, atau PDF.';
        $file = $request->validate([
            // "mimes" memeriksa isi berkas, "extensions" memeriksa nama berkas.
            'file' => ['required', 'file', "mimes:$extensions", "extensions:$extensions", "max:$max"],
        ], ['file.mimes' => $typesMessage, 'file.extensions' => $typesMessage, 'file.max' => 'Ukuran berkas maksimal '.round($max / 1024, 1).' MB.', 'file.uploaded' => 'Berkas gagal diunggah. Periksa ukurannya.']);
        $this->service->add($report, AttachmentType::from($data['type']), $file['file'], $request->user(), $data['description'] ?? null);

        return back()->with('success', 'Bukti diunggah.');
    }

    public function scanTransfer(Request $request, DailyCloseShift $report)
    {
        $this->authorize('attach', $report);
        $max = AttachmentService::maxKb();
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', "max:$max"],
        ]);

        $attachment = $this->service->add($report, AttachmentType::AgrinasTransfer, $data['file'], $request->user());
        $text = '';
        $ocrAvailable = false;
        try {
            $process = new Process(['tesseract', $data['file']->getRealPath(), 'stdout', '-l', 'eng']);
            $process->setTimeout(20);
            $process->run();
            if ($process->isSuccessful()) {
                $text = $process->getOutput();
                $ocrAvailable = true;
            }
        } catch (\Throwable) {
            // Evidence is already saved; OCR is an optional convenience.
        }

        return response()->json([
            'attachment_id' => $attachment->id,
            'amount' => $this->readTransferAmount($text),
            'destination' => $this->readTransferDestination($text),
            'reference' => $this->readTransferReference($text),
            'transferred_at' => $this->readTransferTime($text),
            'ocr_available' => $ocrAvailable,
        ]);
    }

    private function readTransferAmount(string $text): ?int
    {
        if (preg_match('/\bRp\.?\s*([0-9][0-9., ]{2,})/iu', $text, $match) !== 1) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $match[1]);

        return $digits !== '' && strlen($digits) <= 12 ? (int) $digits : null;
    }

    private function readTransferReference(string $text): ?string
    {
        if (preg_match('/(?:ref(?:erence)?\s*id|(?:no\.?|nomor)\s*ref(?:erensi)?|referensi|reference(?:\s*(?:no\.?|number|id))?|(?:no\.?|nomor)\s*(?:id\s*)?transaksi|id\s*transaksi)\s*[:#-]?\s*([A-Z0-9][A-Z0-9-]{5,39})/iu', $text, $match) !== 1) {
            return null;
        }

        return strtoupper($match[1]);
    }

    private function readTransferDestination(string $text): ?string
    {
        $digits = preg_replace('/\D/', '', $text);
        if (str_contains($digits, '2047551278')) {
            return 'PT Agrinas Pangan Nusantara - BNI 2047551278';
        }
        if (str_contains($digits, '039001001976308')) {
            return 'PT Agrinas Pangan Nusantara - BRI 039001001976308';
        }

        return null;
    }

    private function readTransferTime(string $text): ?string
    {
        if (preg_match('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})[ ,T]+(\d{1,2}):(\d{2})(?::\d{2})?/u', $text, $match) === 1) {
            $day = (int) $match[1];
            $month = (int) $match[2];
            $year = (int) $match[3];
            if (checkdate($month, $day, $year) && (int) $match[4] < 24) {
                return sprintf('%04d-%02d-%02dT%02d:%02d', $year, $month, $day, (int) $match[4], (int) $match[5]);
            }
        }
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})[ T]+(\d{2}):(\d{2})/u', $text, $match) === 1
            && checkdate((int) $match[2], (int) $match[3], (int) $match[1]) && (int) $match[4] < 24 && (int) $match[5] < 60) {
            return sprintf('%04d-%02d-%02dT%02d:%02d', (int) $match[1], (int) $match[2], (int) $match[3], (int) $match[4], (int) $match[5]);
        }

        return null;
    }

    public function show(CloseShiftAttachment $attachment)
    {
        $this->authorize('view', $attachment->report);

        return Storage::disk(config('closeshift.attachment_disk'))->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(CloseShiftAttachment $attachment)
    {
        $this->authorize('update', $attachment->report);
        $this->service->remove($attachment);

        return back()->with('success', 'Bukti dihapus.');
    }
}
