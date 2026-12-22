<?php

namespace App\Services;

use App\Support\ReportTable;
use Dompdf\Dompdf;
use Dompdf\Options;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ReportExporter
{
    public function excel(ReportTable $t, string $name): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'rekap');
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Rekap');
        $i = 1;
        foreach ($t->columns as $key => [$label, $type]) {
            $longest = max([mb_strlen($label), ...array_map(fn ($r) => mb_strlen(ReportTable::text($r[$key], $type)), $t->rows)]);
            $sheet->setColumnWidth(min(60, $longest + 4), $i++);
        }

        // StringCell dipakai eksplisit agar teks berawalan "=" tidak pernah menjadi rumus.
        $text = fn (?string $v, ?Style $s = null) => new Cell\StringCell((string) $v, $s);
        $bold = (new Style)->setFontBold();
        $head = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('1F5F3F');
        $num = (new Style)->setFormat('#,##0');
        $numBold = (new Style)->setFormat('#,##0')->setFontBold();
        $date = (new Style)->setFormat('dd/mm/yyyy');

        $writer->addRow(new Row([$text($t->title, (new Style)->setFontBold()->setFontSize(14))]));
        $writer->addRow(new Row([$text($t->subtitle)]));
        $writer->addRow(new Row([$text('Dicetak '.now()->format('d/m/Y H:i').'. Nominal dalam rupiah.')]));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row(array_map(fn ($c) => $text($c[0], $head), array_values($t->columns))));
        foreach ($t->rows as $r) {
            $cells = [];
            foreach ($t->columns as $k => [, $type]) {
                $cells[] = match (true) {
                    $r[$k] === null => $text('-'),
                    is_int($r[$k]) => new Cell\NumericCell($r[$k], $num),
                    $type === 'date' => new Cell\DateTimeCell(new \DateTimeImmutable($r[$k]), $date),
                    default => $text(ReportTable::text($r[$k], $type)),
                };
            }
            $writer->addRow(new Row($cells));
        }
        if ($totals = $t->totals()) {
            $cells = [];
            foreach (array_keys($t->columns) as $n => $k) {
                $cells[] = isset($totals[$k]) ? new Cell\NumericCell($totals[$k], $numBold) : $text($n === 0 ? 'Total' : '', $bold);
            }
            $writer->addRow(new Row($cells));
        }
        $writer->close();

        return response()->download($path, "$name.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function pdf(ReportTable $t, string $name): Response
    {
        return $this->render('pdf.table', ['t' => $t], $name, count($t->columns) > 6 ? 'landscape' : 'portrait');
    }

    public function render(string $view, array $data, string $name, string $orientation = 'portrait'): Response
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'tempDir' => sys_get_temp_dir(), 'fontCache' => $this->fontCache()]));
        $pdf->setPaper('A4', $orientation);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->render();
        $c = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $c->page_text(36, $c->get_height() - 28, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"$name.pdf\""]);
    }

    private function fontCache(): string
    {
        $dir = storage_path('framework/cache/dompdf');
        is_dir($dir) || mkdir($dir, 0775, true);

        return $dir;
    }
}
