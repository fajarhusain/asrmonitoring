<?php

namespace App\Services;

use App\Enums\ReconItem;
use App\Enums\ReconStatus;
use App\Enums\ReportStatus;
use App\Models\Kdmp;
use App\Models\Kecamatan;
use App\Support\ReportFilter;
use App\Support\ReportTable;
use Illuminate\Support\Facades\DB;

class ReportBuilder
{
    public const REPORTS = [
        'omzet-harian' => 'Rekap omzet harian seluruh KDMP',
        'omzet-kdmp' => 'Rekap omzet per KDMP',
        'metode-pembayaran' => 'Rekap tunai, QRIS, dan EDC',
        'setoran-tunai' => 'Rekap setoran tunai',
        'transfer-agrinas' => 'Rekap transfer omzet ke Agrinas',
        'settlement' => 'Rekap settlement QRIS dan EDC',
        'belum-masuk' => 'Daftar laporan belum masuk',
        'perlu-revisi' => 'Daftar laporan perlu revisi',
        'selisih' => 'Rekap selisih transaksi',
        'bulanan' => 'Rekap bulanan',
    ];

    private const SALES = ['reports' => ['Laporan', 'int'], 'cash' => ['Tunai', 'money'], 'qris' => ['QRIS', 'money'], 'edc' => ['EDC', 'money'], 'other' => ['Lainnya', 'money'], 'gross_total' => ['Omzet bruto', 'money']];

    private const WHERE = ['operational_date' => ['Tanggal', 'date'], 'kecamatan' => ['Kecamatan', 'text'], 'kdmp' => ['KDMP', 'text'], 'shift' => ['Shift', 'text']];

    public function __construct(private ReportQuery $query, private ShiftCalendar $calendar) {}

    public function build(string $key, ReportFilter $f): ReportTable
    {
        [$columns, $rows] = match ($key) {
            'omzet-harian' => [
                ['period' => ['Tanggal', 'date'], 'kdmps' => ['KDMP melapor', 'count']] + self::SALES,
                $this->query->totals($f, dateExpr: ReportQuery::day())->get()],
            'omzet-kdmp' => [
                ['kecamatan' => ['Kecamatan', 'text'], 'kdmp_code' => ['Kode', 'text'], 'kdmp' => ['KDMP', 'text']] + self::SALES,
                $this->query->totals($f, ['kecamatan', 'kdmp', 'kdmp_code'])->get()],
            'metode-pembayaran' => [
                self::WHERE + array_diff_key(self::SALES, ['reports' => 1]) + ['status' => ['Status', 'text']],
                $this->detail($f)],
            'setoran-tunai' => [
                self::WHERE + ['cash' => ['Tunai diterima', 'money'], 'deposited' => ['Disetor', 'money'], 'status' => ['Status', 'text']],
                $this->detail($f)],
            'transfer-agrinas' => [
                self::WHERE + ['gross_total' => ['Omzet bruto', 'money'], 'transferred' => ['Ditransfer', 'money'], 'references' => ['No. referensi', 'text'], 'status' => ['Status', 'text']],
                $this->transfers($f)],
            'settlement' => [
                self::WHERE + ['qris' => ['QRIS bruto', 'money'], 'qris_gross' => ['Settlement QRIS bruto', 'money'], 'qris_fee' => ['Biaya QRIS', 'money'], 'qris_net' => ['QRIS bersih', 'money'], 'edc' => ['EDC bruto', 'money'], 'edc_gross' => ['Settlement EDC bruto', 'money'], 'edc_fee' => ['Biaya EDC', 'money'], 'edc_net' => ['EDC bersih', 'money']],
                $this->detail($f)->filter(fn ($r) => $r->qris + $r->edc + $r->qris_gross + $r->edc_gross > 0)->values()],
            'belum-masuk' => [
                self::WHERE + ['deadline' => ['Batas lapor', 'text'], 'state' => ['Keterangan', 'text']],
                $this->missing($f)],
            'perlu-revisi' => [
                self::WHERE + ['gross_total' => ['Omzet bruto', 'money'], 'verifier' => ['Pemeriksa', 'text'], 'verified_at' => ['Waktu', 'text'], 'note' => ['Catatan', 'text']],
                $this->revisions($f)],
            'selisih' => [
                self::WHERE + ['item' => ['Pemeriksaan', 'text'], 'reference' => ['Seharusnya', 'money'], 'actual_amount' => ['Aktual', 'money'], 'difference' => ['Selisih', 'money'], 'recon' => ['Status', 'text'], 'difference_note' => ['Penjelasan manajer', 'text']],
                $this->differences($f)],
            'bulanan' => [
                ['period' => ['Bulan', 'month'], 'kecamatan' => ['Kecamatan', 'text'], 'kdmp' => ['KDMP', 'text']] + self::SALES + ['deposited' => ['Setor tunai', 'money'], 'transferred' => ['Transfer Agrinas', 'money'], 'qris_net' => ['QRIS bersih', 'money'], 'edc_net' => ['EDC bersih', 'money']],
                $this->query->totals($f, dateExpr: ReportQuery::day(length: 7))->addSelect('kecamatan', 'kdmp')->groupBy('kecamatan', 'kdmp', 'kdmp_id')->orderBy('kecamatan')->orderBy('kdmp')->get()],
        };

        return new ReportTable(self::REPORTS[$key], $columns, $rows->map(fn ($r) => (array) $r)->all(), $this->subtitle($key, $f));
    }

    private function detail(ReportFilter $f)
    {
        return $this->query->rows($f)->orderBy('operational_date')->orderBy('kecamatan')->orderBy('kdmp')->orderBy('shift')->get()
            ->each(fn ($r) => $r->status = ReportStatus::from($r->status)->label());
    }

    private function transfers(ReportFilter $f)
    {
        $rows = $this->detail($f);
        $refs = $this->query->scope(DB::table('daily_close_shifts as r'), $f)->join('agrinas_transfers as t', 't.daily_close_shift_id', '=', 'r.id')
            ->orderBy('t.transferred_at')->get(['r.id', 't.reference', 't.transferred_at'])->groupBy('id');

        return $rows->each(fn ($r) => $r->references = ($refs[$r->id] ?? collect())->map(fn ($t) => $t->reference.' ('.date('d/m/Y H:i', strtotime($t->transferred_at)).')')->implode('; '));
    }

    private function missing(ReportFilter $f)
    {
        $out = [];
        foreach ($this->calendar->slots($f) as $s) {
            if ($s['state'] === 'missing') {
                $out[] = ['operational_date' => $s['date'], 'kecamatan' => $s['kdmp']->kecamatan->name, 'kdmp' => $s['kdmp']->name, 'shift' => $s['shift']->name,
                    'deadline' => $s['deadline']->format('d/m/Y H:i'),
                    'state' => ($s['status'] === 'draft' ? 'Masih draft' : 'Belum dibuat').($s['deadline']->isPast() ? ', lewat batas' : '')];
            }
        }

        return collect($out);
    }

    private function revisions(ReportFilter $f)
    {
        $latest = DB::table('close_shift_verifications')->selectRaw('daily_close_shift_id, MAX(id) AS vid')->groupBy('daily_close_shift_id');

        $corrections = DB::table('close_shift_corrections as c')->join('users as u', 'u.id', '=', 'c.decided_by')->where('c.status', 'approved')
            ->join('daily_close_shifts as r', 'r.id', '=', 'c.daily_close_shift_id')->where('r.status', ReportStatus::Revision->value)
            ->orderBy('c.id')->get(['c.daily_close_shift_id', 'c.decided_at', 'c.decision_note', 'u.name'])->keyBy('daily_close_shift_id');

        return $this->query->rows($f, [ReportStatus::Revision->value])
            ->leftJoinSub($latest, 'lv', 'lv.daily_close_shift_id', '=', 'r.id')
            ->leftJoin('close_shift_verifications as v', 'v.id', '=', 'lv.vid')
            ->leftJoin('users as u', 'u.id', '=', 'v.verified_by')
            ->addSelect('v.note', 'v.verified_at', 'u.name as verifier')
            ->orderBy('operational_date')->orderBy('kdmp')->get()
            ->each(function ($r) use ($corrections) {
                // Laporan yang dibuka lewat koreksi memakai catatan persetujuan koreksi, bukan catatan verifikasi lama.
                $c = $corrections[$r->id] ?? null;
                if ($c && $c->decided_at >= $r->verified_at) {
                    [$r->verifier, $r->verified_at, $r->note] = [$c->name, $c->decided_at, 'Koreksi: '.$c->decision_note];
                }
                $r->verified_at = $r->verified_at ? date('d/m/Y H:i', strtotime($r->verified_at)) : null;
            });
    }

    private function differences(ReportFilter $f)
    {
        return $this->query->rows($f)
            ->join('financial_reconciliation as fr', 'fr.daily_close_shift_id', '=', 'r.id')
            ->whereIn('fr.status', [ReconStatus::Difference->value, ReconStatus::Waiting->value])
            ->addSelect('fr.item', 'fr.actual_amount', 'fr.difference', 'fr.status as recon', 'r.difference_note')
            ->selectRaw('COALESCE(fr.expected_amount, fr.basis_amount) AS reference')
            ->orderBy('operational_date')->orderBy('kecamatan')->orderBy('kdmp')->orderBy('shift')->get()
            ->each(function ($r) {
                $r->item = ReconItem::from($r->item)->label();
                $r->recon = ReconStatus::from($r->recon)->label();
            });
    }

    private function subtitle(string $key, ReportFilter $f): string
    {
        $d = fn ($x) => date('d/m/Y', strtotime($x));
        $parts = ['Periode '.$d($f->from).($f->from === $f->to ? '' : ' s.d. '.$d($f->to))];
        if ($f->kecamatanId !== null) {
            $parts[] = 'Kecamatan '.Kecamatan::find($f->kecamatanId)?->name;
        }
        if ($f->kdmpId !== null) {
            $parts[] = Kdmp::find($f->kdmpId)?->name;
        }
        if ($key === 'belum-masuk' || $key === 'perlu-revisi') {
            return implode(' · ', array_filter($parts));
        }
        $parts[] = $f->status ? 'Status: '.ReportStatus::from($f->status)->label() : 'Status: menunggu verifikasi dan terverifikasi';

        return implode(' · ', array_filter($parts));
    }
}
