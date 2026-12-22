<?php

namespace App\Http\Controllers;

use App\Services\ReportBuilder;
use App\Services\ReportExporter;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExportController extends Controller
{
    /** Manajer hanya mendapat laporan yang masuk akal untuk satu KDMP, dan datanya selalu dibatasi ke KDMP miliknya. */
    private const MANAGER = ['metode-pembayaran', 'setoran-tunai', 'transfer-agrinas', 'settlement', 'belum-masuk', 'selisih', 'bulanan'];

    public function index(Request $request, ReportBuilder $builder)
    {
        $user = $request->user();
        $available = $user->isAsr() ? ReportBuilder::REPORTS : array_intersect_key(ReportBuilder::REPORTS, array_flip(self::MANAGER));
        $key = $request->query('report');
        $key = is_string($key) && isset($available[$key]) ? $key : array_key_first($available);
        $f = ReportFilter::fromRequest($request, $user, today()->startOfMonth()->format('Y-m-d'));
        $table = $builder->build($key, $f);

        return Inertia::render('Exports/Index', [
            'available' => $available, 'report' => $key, 'filters' => $f->toArray(), 'options' => $user->isAsr() ? HomeController::filterOptions($user) : null,
            'table' => ['title' => $table->title, 'subtitle' => $table->subtitle, 'columns' => $table->columns, 'rows' => array_slice($table->rows, 0, 100), 'count' => count($table->rows), 'totals' => $table->totals()],
        ]);
    }

    public function download(Request $request, string $report, string $format, ReportBuilder $builder, ReportExporter $exporter)
    {
        $user = $request->user();
        abort_unless(isset(ReportBuilder::REPORTS[$report]), 404);
        abort_unless($user->isAsr() || in_array($report, self::MANAGER, true), 403);
        $f = ReportFilter::fromRequest($request, $user, today()->startOfMonth()->format('Y-m-d'));
        $table = $builder->build($report, $f);
        $name = "$report-{$f->from}-{$f->to}";
        if ($format === 'xlsx') {
            return $exporter->excel($table, $name);
        }
        if (count($table->rows) > config('closeshift.pdf_max_rows')) {
            return back()->withErrors(['report' => 'Data '.number_format(count($table->rows), 0, ',', '.').' baris terlalu panjang untuk PDF. Persempit filter atau unduh Excel.']);
        }

        return $exporter->pdf($table, $name);
    }
}
