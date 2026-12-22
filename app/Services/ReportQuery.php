<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Support\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Satu baris per laporan close shift, lengkap dengan total tiap metode, setoran, transfer, dan settlement. */
class ReportQuery
{
    public const MONEY = ['cash', 'qris', 'edc', 'other', 'gross_total', 'deposited', 'transferred', 'qris_gross', 'qris_fee', 'qris_net', 'edc_gross', 'edc_fee', 'edc_net'];

    public function rows(ReportFilter $f, ?array $statuses = null): Builder
    {
        $statuses ??= $f->status ? [$f->status] : ReportStatus::counted();
        $sum = fn (string $table, string $cols) => DB::table($table)->selectRaw("daily_close_shift_id, $cols")->groupBy('daily_close_shift_id');
        $case = fn (string $col, string $key, string $val, string $as) => "SUM(CASE WHEN $key = '$val' THEN $col ELSE 0 END) AS $as";

        return $this->scope(DB::table('daily_close_shifts as r'), $f)
            ->whereIn('r.status', $statuses)
            ->join('kecamatans as kc', 'kc.id', '=', 'k.kecamatan_id')
            ->join('shifts as s', 's.id', '=', 'r.shift_id')
            ->leftJoinSub($sum('daily_payment_details', implode(', ', array_map(fn ($m) => $case('gross_amount', 'method', $m, $m), ['cash', 'qris', 'edc', 'other']))), 'p', 'p.daily_close_shift_id', '=', 'r.id')
            ->leftJoinSub($sum('daily_cash_deposits', 'SUM(amount) AS deposited'), 'd', 'd.daily_close_shift_id', '=', 'r.id')
            ->leftJoinSub($sum('agrinas_transfers', 'SUM(amount) AS transferred'), 't', 't.daily_close_shift_id', '=', 'r.id')
            ->leftJoinSub($sum('settlement_records', implode(', ', array_merge(...array_map(fn ($c) => array_map(fn ($a) => $case($a.'_amount', 'channel', $c, "{$c}_$a"), ['gross', 'fee', 'net']), ['qris', 'edc'])))), 'st', 'st.daily_close_shift_id', '=', 'r.id')
            ->select('r.id', 'r.kdmp_id', 'r.operational_date', 'r.status', 'r.submitted_at', 'r.gross_total', 'k.code as kdmp_code', 'k.name as kdmp', 'kc.id as kecamatan_id', 'kc.name as kecamatan', 's.name as shift')
            ->selectRaw(implode(', ', array_map(fn ($c) => "COALESCE($c, 0) AS $c", array_diff(self::MONEY, ['gross_total', 'qris', 'edc']))).', COALESCE(p.qris, 0) AS qris, COALESCE(p.edc, 0) AS edc');
    }

    /** @param list<string> $group kolom pengelompokan dari rows() */
    public function totals(ReportFilter $f, array $group = [], ?string $dateExpr = null): Builder
    {
        $q = DB::query()->fromSub($this->rows($f), 'x')
            ->selectRaw('COUNT(*) AS reports, COUNT(DISTINCT kdmp_id) AS kdmps, '.implode(', ', array_map(fn ($c) => "COALESCE(SUM($c), 0) AS $c", self::MONEY)));
        foreach ($group as $g) {
            $q->addSelect($g)->groupBy($g)->orderBy($g);
        }
        if ($dateExpr) {
            $q->selectRaw("$dateExpr AS period")->groupByRaw($dateExpr)->orderByRaw($dateExpr);
        }

        return $q;
    }

    /** Total seluruh periode untuk dashboard; tiap tabel dijumlahkan sendiri agar tetap cepat pada data setahun. */
    public function summary(ReportFilter $f): array
    {
        $base = fn () => $this->scope(DB::table('daily_close_shifts as r'), $f)->whereIn('r.status', $f->status ? [$f->status] : ReportStatus::counted());
        $out = array_fill_keys(['reports', 'kdmps', ...self::MONEY], 0);
        $head = $base()->selectRaw('COUNT(*) AS reports, COUNT(DISTINCT r.kdmp_id) AS kdmps, COALESCE(SUM(r.gross_total), 0) AS gross_total')->first();
        foreach ($head as $key => $v) {
            $out[$key] = (int) $v;
        }
        foreach ($base()->join('daily_payment_details as p', 'p.daily_close_shift_id', '=', 'r.id')->groupBy('p.method')->selectRaw('p.method, SUM(p.gross_amount) AS n')->pluck('n', 'method') as $m => $n) {
            $out[$m] = (int) $n;
        }
        $out['deposited'] = (int) $base()->join('daily_cash_deposits as d', 'd.daily_close_shift_id', '=', 'r.id')->sum('d.amount');
        $out['transferred'] = (int) $base()->join('agrinas_transfers as t', 't.daily_close_shift_id', '=', 'r.id')->sum('t.amount');
        foreach ($base()->join('settlement_records as s', 's.daily_close_shift_id', '=', 'r.id')->groupBy('s.channel')
            ->selectRaw('s.channel, SUM(s.gross_amount) AS gross, SUM(s.fee_amount) AS fee, SUM(s.net_amount) AS net')->get() as $s) {
            foreach (['gross', 'fee', 'net'] as $c) {
                $out["{$s->channel}_$c"] = (int) $s->$c;
            }
        }

        return $out;
    }

    /** @return array<string,array{reports:int,total:int,cash:int,qris:int,edc:int,other:int}> omzet per tanggal */
    public function daily(ReportFilter $f): array
    {
        $base = fn () => $this->scope(DB::table('daily_close_shifts as r'), $f)->whereIn('r.status', $f->status ? [$f->status] : ReportStatus::counted())->groupBy('r.operational_date');
        $out = [];
        foreach ($base()->selectRaw('r.operational_date AS d, COUNT(*) AS reports, SUM(r.gross_total) AS total')->get() as $r) {
            $out[substr($r->d, 0, 10)] = ['reports' => (int) $r->reports, 'total' => (int) $r->total, 'cash' => 0, 'qris' => 0, 'edc' => 0, 'other' => 0];
        }
        foreach ($base()->join('daily_payment_details as p', 'p.daily_close_shift_id', '=', 'r.id')->groupBy('p.method')->selectRaw('r.operational_date AS d, p.method, SUM(p.gross_amount) AS n')->get() as $r) {
            $out[substr($r->d, 0, 10)][$r->method] = (int) $r->n;
        }

        return $out;
    }

    /** Ekspresi YYYY-MM-DD yang sama hasilnya di MySQL/MariaDB dan SQLite. */
    public static function day(string $col = 'operational_date', int $length = 10): string
    {
        return "SUBSTR($col, 1, $length)";
    }

    public function scope(Builder $q, ReportFilter $f): Builder
    {
        return $q->join('kdmps as k', 'k.id', '=', 'r.kdmp_id')
            ->where('r.operational_date', '>=', $f->from)->where('r.operational_date', '<', $f->before())
            ->when($f->kdmpId !== null, fn ($q) => $q->where('r.kdmp_id', $f->kdmpId))
            ->when($f->kecamatanId !== null, fn ($q) => $q->where('k.kecamatan_id', $f->kecamatanId))
            ->when($f->allowedKecamatanIds !== null, fn ($q) => $q->whereIn('k.kecamatan_id', $f->allowedKecamatanIds));
    }
}
