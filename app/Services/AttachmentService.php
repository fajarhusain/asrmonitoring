<?php

namespace App\Services;

use App\Enums\AttachmentType;
use App\Enums\ReportStatus;
use App\Models\CloseShiftAttachment;
use App\Models\DailyCloseShift;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AttachmentService
{
    public function __construct(private CloseShiftService $reports, private AuditLogger $audit) {}

    /** Batas nyata: pengaturan aplikasi atau batas unggah PHP di server, mana yang lebih kecil. */
    public static function maxKb(): int
    {
        return (int) min(config('closeshift.attachment_max_kb'), intdiv((int) UploadedFile::getMaxFilesize(), 1024));
    }

    public function add(DailyCloseShift $report, AttachmentType $type, UploadedFile $file, User $user, ?string $description = null): CloseShiftAttachment
    {
        $disk = Storage::disk(config('closeshift.attachment_disk'));
        // Nama acak; nama asli hanya disimpan di database.
        $path = $file->store("close-shift/{$report->id}", config('closeshift.attachment_disk'));
        if (! $path) {
            throw ValidationException::withMessages(['file' => 'Berkas gagal disimpan. Coba lagi.']);
        }

        try {
            return DB::transaction(function () use ($report, $type, $file, $user, $path, $description) {
                $report = $this->reports->lock($report);
                if (! $report->status->editable() && $report->status !== ReportStatus::Submitted) {
                    throw ValidationException::withMessages(['file' => 'Bukti tidak bisa ditambah pada laporan berstatus "'.$report->status->label().'".']);
                }
                if ($report->attachments()->where('type', $type->value)->count() >= config('closeshift.attachment_max_per_type')) {
                    throw ValidationException::withMessages(['file' => 'Jumlah berkas untuk jenis bukti ini sudah maksimal.']);
                }
                $a = $report->attachments()->create([
                    'type' => $type,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                    'description' => $description ? mb_substr(trim($description), 0, 1000) : null,
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'uploaded_by' => $user->id,
                ]);
                $this->audit->log('bukti.diunggah', $a, null, ['jenis' => $type->label(), 'nama' => $a->original_name, 'keterangan' => $a->description, 'sha256' => $a->sha256]);

                return $a;
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    /** Hanya disembunyikan (soft delete); berkasnya tetap tersimpan untuk audit. */
    public function remove(CloseShiftAttachment $a): void
    {
        DB::transaction(function () use ($a) {
            $report = $this->reports->lock($a->report);
            if (! $report->status->editable()) {
                throw ValidationException::withMessages(['file' => 'Bukti tidak bisa dihapus setelah laporan dikirim.']);
            }
            $a->delete();
            $this->audit->log('bukti.dihapus', $a, ['jenis' => $a->type->label(), 'nama' => $a->original_name, 'sha256' => $a->sha256]);
        });
    }
}
