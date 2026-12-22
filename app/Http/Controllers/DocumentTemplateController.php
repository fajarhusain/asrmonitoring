<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\DailyCloseShift;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentTemplateController extends Controller
{
    public function store(Request $request, AuditLogger $audit)
    {
        $max = AttachmentService::maxKb();
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:docx', 'extensions:docx', "max:$max"],
        ], ['file.mimes' => 'Template otomatis harus berupa DOCX.', 'file.extensions' => 'Template otomatis harus berupa DOCX.', 'file.max' => 'Ukuran template maksimal '.round($max / 1024, 1).' MB.']);
        $file = $data['file'];
        if (! $this->containsPlaceholders($file->getRealPath())) {
            return back()->withErrors(['file' => 'Template DOCX harus memuat penanda otomatis untuk nomor BA, identitas, nama manajer/ASR, rincian selisih, catatan, dan {{LAMPIRAN_BUKTI}}.']);
        }
        $disk = Storage::disk(config('closeshift.attachment_disk'));
        $path = $file->store('templates/difference-minutes', config('closeshift.attachment_disk'));
        if (! $path) {
            return back()->withErrors(['file' => 'Template gagal disimpan. Coba lagi.']);
        }

        $template = DocumentTemplate::firstOrNew(['key' => 'difference_minutes']);
        $before = $template->exists ? ['name' => $template->original_name] : null;
        $oldPath = $template->path;
        $template->fill([
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ])->save();
        $audit->log('template.berita_acara.diperbarui', $template, $before, ['name' => $template->original_name]);
        if ($oldPath && $oldPath !== $path) {
            $disk->delete($oldPath);
        }

        return back()->with('success', 'Template berita acara selisih berhasil disimpan.');
    }

    public function show()
    {
        $template = DocumentTemplate::where('key', 'difference_minutes')->firstOrFail();
        $disk = Storage::disk(config('closeshift.attachment_disk'));
        $bytes = $disk->exists($template->path) ? $disk->get($template->path) : '';
        if (! $this->containsCurrentPlaceholders($bytes)) {
            $builtin = resource_path('templates/ba-kesalahan-input-close-shift.docx');
            abort_unless(is_file($builtin), 404);

            return response()->download($builtin, 'Template-Berita-Acara-Kesalahan-Input.docx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return $disk->download($template->path, $template->original_name, [
            'Content-Type' => $template->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function forReport(Request $request, DailyCloseShift $report)
    {
        $this->authorize('view', $report);
        $template = DocumentTemplate::where('key', 'difference_minutes')->firstOrFail();
        abort_unless(str_ends_with(strtolower($template->original_name), '.docx'), 422, 'Template berita acara harus berupa DOCX agar data laporan bisa diisi otomatis.');
        $report->loadMissing(['kdmp.kecamatan', 'shift', 'reconciliation', 'submitter', 'verifier', 'normalizer', 'payments', 'attachments']);
        abort_unless($report->normalized_at || $report->reconciliation->contains(fn ($row) => $row->status->value === 'difference'), 404);

        $manager = $request->user()->role === Role::Manager
            ? $request->user()
            : ($report->submitter ?? User::where('kdmp_id', $report->kdmp_id)->where('role', Role::Manager->value)->where('is_active', true)->orderBy('id')->first());
        $asr = $report->normalizer ?? $report->verifier
            ?? User::where('role', Role::AsrArea->value)->where('is_active', true)
                ->whereHas('kecamatans', fn ($q) => $q->whereKey($report->kdmp->kecamatan_id))->orderBy('id')->first()
            ?? User::where('role', Role::AsrVerifier->value)->where('is_active', true)
                ->whereHas('kecamatans', fn ($q) => $q->whereKey($report->kdmp->kecamatan_id))->orderBy('id')->first();

        $differences = $report->reconciliation->where('status.value', 'difference')->values();
        $today = now();
        $weekdays = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $before = $report->normalization_before ?? [
            'gross_total' => $report->gross_total,
            'payments' => $report->payments->mapWithKeys(fn ($p) => [$p->method->value => $p->gross_amount])->all(),
        ];
        $original = ['gross_total' => (int) ($before['gross_total'] ?? $report->gross_total)];
        foreach (['cash', 'qris', 'edc', 'other'] as $key) {
            $original[$key] = (int) ($before['payments'][$key] ?? 0);
        }
        $corrected = ['gross_total' => $report->gross_total] + $report->payments->mapWithKeys(fn ($p) => [$p->method->value => $p->gross_amount])->all();
        $normalizationNote = trim((string) ($report->normalization_note ?: $report->difference_note));
        $values = [
            '{{NOMOR_BA}}' => 'BA-SLS/'.$report->kdmp->code.'/'.$report->operational_date->format('Ymd').'/'.$report->id,
            '{{NAMA_KDMP}}' => $report->kdmp->name,
            '{{DESA_KELURAHAN}}' => $report->kdmp->village ?: '-',
            '{{KECAMATAN}}' => $report->kdmp->kecamatan->name,
            '{{KODE_KDMP}}' => $report->kdmp->code,
            '{{TANGGAL_OPERASIONAL}}' => $weekdays[$report->operational_date->dayOfWeek].', '.$report->operational_date->format('d').' '.$months[(int) $report->operational_date->format('n')].' '.$report->operational_date->format('Y'),
            '{{NAMA_SHIFT}}' => $report->shift->name,
            '{{WAKTU_CLOSE}}' => $report->closed_at?->format('H:i') ?? '................................',
            '{{NAMA_MANAJER}}' => $manager?->name ?? '................................................',
            '{{NAMA_ASR}}' => $asr?->name ?? 'ASR Wilayah',
            '{{HARI_PENGISIAN}}' => $weekdays[$today->dayOfWeek],
            '{{TANGGAL_PENGISIAN}}' => $today->format('d'),
            '{{BULAN_PENGISIAN}}' => $months[(int) $today->format('n')],
            '{{TAHUN_PENGISIAN}}' => $today->format('Y'),
            '{{CATATAN_SELISIH}}' => $normalizationNote ?: 'Menunggu catatan hasil pemeriksaan ASR.',
            '{{KRONOLOGI}}' => 'Kesalahan input menyebabkan selisih pada pemeriksaan sistem. Nilai yang tercatat sebelum koreksi dan angka yang ditetapkan setelah pemeriksaan ASR dirinci pada tabel berikut. Dasar pemeriksaan: '.($normalizationNote ?: 'bukti close shift yang dilampirkan pada laporan.'),
        ];
        $fields = [
            ['Omzet bruto', 'gross_total', 'Total omzet bruto'], ['Penerimaan tunai', 'cash', 'Total penerimaan tunai'],
            ['Penerimaan QRIS', 'qris', 'Total penerimaan QRIS'], ['Penerimaan EDC/debit', 'edc', 'Total penerimaan EDC/debit'],
            ['Metode pembayaran lain', 'other', 'Total pembayaran metode lain'],
        ];
        foreach ($fields as $i => [$label, $key, $description]) {
            $n = $i + 1;
            $values['{{BARIS_'.$n.'_FIELD}}'] = $label;
            $values['{{BARIS_'.$n.'_AWAL}}'] = $this->rupiah($original[$key] ?? 0);
            $values['{{BARIS_'.$n.'_KOREKSI}}'] = $report->normalized_at ? $this->rupiah($corrected[$key] ?? 0) : 'Menunggu normalisasi ASR';
            $values['{{BARIS_'.$n.'_KETERANGAN}}'] = $description;
        }

        $disk = Storage::disk(config('closeshift.attachment_disk'));
        $templateBytes = $disk->exists($template->path) ? $disk->get($template->path) : '';
        if (! $this->containsCurrentPlaceholders($templateBytes)) {
            $builtin = resource_path('templates/ba-kesalahan-input-close-shift.docx');
            abort_unless(is_file($builtin), 500, 'Format berita acara bawaan tidak tersedia.');
            $templateBytes = file_get_contents($builtin);
        }
        $path = tempnam(sys_get_temp_dir(), 'ba-selisih-');
        if ($path === false) {
            abort(500, 'Dokumen berita acara gagal disiapkan.');
        }
        file_put_contents($path, $templateBytes);
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            @unlink($path);
            abort(500, 'Template berita acara tidak bisa dibuka.');
        }
        [$annexXml, $media] = $this->evidenceAnnex($report->attachments, $disk);
        $relationships = $zip->getFromName('word/_rels/document.xml.rels');
        if (is_string($relationships)) {
            preg_match_all('/\bId="rId(\d+)"/', $relationships, $matches);
            $nextId = empty($matches[1]) ? 1 : max(array_map('intval', $matches[1])) + 1;
            $relationshipXml = '';
            foreach ($media as $i => $attachment) {
                $rid = 'rId'.$nextId++;
                $media[$i]['rid'] = $rid;
                $relationshipXml .= '<Relationship Id="'.$rid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/'.$attachment['filename'].'"/>';
                $zip->addFromString('word/media/'.$attachment['filename'], $attachment['bytes']);
            }
            if ($relationshipXml !== '') {
                $relationships = str_replace('</Relationships>', $relationshipXml.'</Relationships>', $relationships);
                $zip->addFromString('word/_rels/document.xml.rels', $relationships);
                $contentTypes = $zip->getFromName('[Content_Types].xml');
                foreach (array_unique(array_column($media, 'extension')) as $extension) {
                    $mime = $extension === 'png' ? 'image/png' : 'image/jpeg';
                    if (! str_contains($contentTypes, 'Extension="'.$extension.'"')) {
                        $contentTypes = str_replace('</Types>', '<Default Extension="'.$extension.'" ContentType="'.$mime.'"/></Types>', $contentTypes);
                    }
                }
                $zip->addFromString('[Content_Types].xml', $contentTypes);
            }
            $annexXml = $this->insertEvidenceDrawings($annexXml, $media);
        }
        foreach (range(0, $zip->numFiles - 1) as $index) {
            $name = $zip->getNameIndex($index);
            if (! preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $name)) {
                continue;
            }
            $xml = $zip->getFromIndex($index);
            $replace = array_combine(array_keys($values), array_map(fn ($value) => htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8'), array_values($values)));
            $xml = strtr($xml, $replace);
            if ($name === 'word/document.xml') {
                $xml = preg_replace('/<w:p(?:\s[^>]*)?>(?:(?!<\/w:p>).)*\{\{LAMPIRAN_BUKTI\}\}(?:(?!<\/w:p>).)*<\/w:p>/s', $annexXml, $xml, 1) ?? $xml;
                $xml = $this->ensureAnnexStartsOnNewPage($xml);
            }
            $zip->addFromString($name, $xml);
        }
        $zip->close();

        $filename = 'Berita-Acara-Selisih-'.$report->kdmp->code.'-'.$report->operational_date->format('Ymd').'.docx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    private function rupiah(?int $amount): string
    {
        return $amount === null ? '-' : 'Rp '.number_format($amount, 0, ',', '.');
    }

    /** @return array{0:string,1:array<int,array{filename:string,extension:string,bytes:string,caption:string}>} */
    private function evidenceAnnex($attachments, $disk): array
    {
        $rows = '';
        $images = [];
        $index = 0;
        foreach ($attachments->where('type.value', '!=', 'difference_minutes') as $attachment) {
            if (! $disk->exists($attachment->path)) continue;
            $bytes = $disk->get($attachment->path);
            $size = @getimagesizefromstring($bytes);
            $detail = trim((string) $attachment->description);
            $caption = 'Lampiran '.(++$index).' — '.$attachment->original_name;
            if (in_array($attachment->mime, ['image/jpeg', 'image/png'], true) && $size) {
                $extension = $attachment->mime === 'image/png' ? 'png' : 'jpg';
                $imageIndex = count($images) + 1;
                $images[] = ['filename' => 'evidence-'.$imageIndex.'.'.$extension, 'extension' => $extension, 'bytes' => $bytes, 'caption' => $caption];
                $left = $this->textParagraph($caption).'<!--EVIDENCE_IMAGE_'.$imageIndex.'-->';
                $right = $this->textParagraph($detail !== '' ? $detail : 'Bukti pendukung laporan.');
            } else {
                $left = $this->textParagraph($caption);
                $right = $this->textParagraph($detail !== '' ? $detail : 'Dokumen '.$attachment->mime.' terlampir pada laporan.');
            }
            $rows .= $this->evidenceRow($left, $right);
        }
        if ($rows === '') $rows = $this->evidenceRow($this->textParagraph('Tidak ada bukti transaksi yang dilampirkan pada laporan.'), $this->textParagraph('-'));

        $table = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="0" w:type="auto"/><w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid><w:gridCol w:w="5076"/><w:gridCol w:w="5076"/></w:tblGrid>'.$rows.'</w:tbl>';

        return [$table, $images];
    }

    private function evidenceRow(string $left, string $right): string
    {
        return '<w:tr><w:tc><w:tcPr><w:tcW w:w="5076" w:type="dxa"/></w:tcPr>'.$left.'</w:tc><w:tc><w:tcPr><w:tcW w:w="5076" w:type="dxa"/></w:tcPr>'.$right.'</w:tc></w:tr>';
    }

    private function textParagraph(string $text): string
    {
        $text = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<w:p><w:r><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>';
    }

    private function ensureAnnexStartsOnNewPage(string $xml): string
    {
        $heading = 'LAMPIRAN BUKTI PENDUKUNG';
        $position = strpos($xml, $heading);
        if ($position === false) return $xml;

        $beforeHeading = substr($xml, 0, $position);
        preg_match_all('/<w:p(?:\s[^>]*)?>/', $beforeHeading, $paragraphMatches, PREG_OFFSET_CAPTURE);
        $lastParagraph = end($paragraphMatches[0]);
        $paragraphStart = $lastParagraph === false ? false : $lastParagraph[1];
        $paragraphEnd = strpos($xml, '</w:p>', $position);
        if ($paragraphStart === false || $paragraphEnd === false) return $xml;
        $paragraphEnd += strlen('</w:p>');
        $paragraph = substr($xml, $paragraphStart, $paragraphEnd - $paragraphStart);
        if (str_contains($paragraph, '<w:pageBreakBefore')) return $xml;

        $previousEnd = strrpos(substr($xml, 0, $paragraphStart), '</w:p>');
        if ($previousEnd !== false) {
            preg_match_all('/<w:p(?:\s[^>]*)?>/', substr($xml, 0, $previousEnd), $previousMatches, PREG_OFFSET_CAPTURE);
            $previousParagraphMatch = end($previousMatches[0]);
            $previousStart = $previousParagraphMatch === false ? false : $previousParagraphMatch[1];
            if ($previousStart !== false) {
                $previousParagraph = substr($xml, $previousStart, $previousEnd - $previousStart);
                if (preg_match('/<w:br\b[^>]*w:type="page"/', $previousParagraph)) return $xml;
            }
        }

        if (preg_match('/<w:pPr(?:\s[^>]*)?>/', $paragraph, $match, PREG_OFFSET_CAPTURE)) {
            $insertAt = $paragraphStart + $match[0][1] + strlen($match[0][0]);
            return substr_replace($xml, '<w:pageBreakBefore/>', $insertAt, 0);
        }

        $openEnd = strpos($paragraph, '>') + 1;
        return substr_replace($xml, '<w:pPr><w:pageBreakBefore/></w:pPr>', $paragraphStart + $openEnd, 0);
    }

    private function insertEvidenceDrawings(string $annex, array $images): string
    {
        foreach ($images as $index => $image) {
            $info = @getimagesizefromstring($image['bytes']);
            if (! $info) continue;
            [$pixelWidth, $pixelHeight] = $info;
            $scale = min(1, (2.7 * 914400) / max(1, $pixelWidth * 9525), (3.8 * 914400) / max(1, $pixelHeight * 9525));
            $cx = (int) round($pixelWidth * 9525 * $scale);
            $cy = (int) round($pixelHeight * 9525 * $scale);
            $rid = $image['rid'];
            $id = $index + 1;
            $name = htmlspecialchars($image['caption'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $drawing = '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:drawing xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><wp:inline><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$id.'" name="'.$name.'" descr="'.$name.'"/><wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="'.$id.'" name="'.$name.'"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="'.$rid.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
            $annex = str_replace('<!--EVIDENCE_IMAGE_'.($index + 1).'-->', $drawing, $annex);
        }

        return $annex;
    }

    private function containsPlaceholders(string $path): bool
    {
        return $this->containsCurrentPlaceholders((string) file_get_contents($path));
    }

    private function containsCurrentPlaceholders(string $bytes): bool
    {
        $path = tempnam(sys_get_temp_dir(), 'ba-template-check-');
        if ($path === false) return false;
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) { @unlink($path); return false; }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);
        if (! is_string($xml)) return false;
        $required = ['{{NOMOR_BA}}', '{{NAMA_KDMP}}', '{{DESA_KELURAHAN}}', '{{KECAMATAN}}', '{{KODE_KDMP}}', '{{TANGGAL_OPERASIONAL}}', '{{NAMA_SHIFT}}', '{{WAKTU_CLOSE}}', '{{NAMA_MANAJER}}', '{{NAMA_ASR}}', '{{HARI_PENGISIAN}}', '{{TANGGAL_PENGISIAN}}', '{{BULAN_PENGISIAN}}', '{{TAHUN_PENGISIAN}}', '{{CATATAN_SELISIH}}', '{{KRONOLOGI}}', '{{LAMPIRAN_BUKTI}}'];
        foreach (range(1, 5) as $i) {
            array_push($required, '{{BARIS_'.$i.'_FIELD}}', '{{BARIS_'.$i.'_AWAL}}', '{{BARIS_'.$i.'_KOREKSI}}', '{{BARIS_'.$i.'_KETERANGAN}}');
        }

        foreach ($required as $placeholder) {
            if (! str_contains($xml, $placeholder)) {
                return false;
            }
        }

        return true;
    }
}
