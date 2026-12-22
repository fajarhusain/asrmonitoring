<?php

namespace App\Support;

/** Kolom: kunci => [judul, tipe]; tipe: text | date | month | int | count | money. */
final class ReportTable
{
    public function __construct(public string $title, public array $columns, public array $rows, public string $subtitle)
    {
        foreach ($this->rows as &$row) {
            $clean = [];
            foreach ($columns as $key => [, $type]) {
                $v = $row[$key] ?? null;
                $clean[$key] = match (true) {
                    $v === null => null,
                    in_array($type, ['money', 'int', 'count'], true) => (int) $v,
                    $type === 'date' => substr((string) $v, 0, 10),
                    default => (string) $v,
                };
            }
            $row = $clean;
        }
    }

    /** Hanya nominal dan jumlah laporan yang dijumlahkan; "KDMP melapor" bukan angka yang bisa ditotal. */
    public function totals(): ?array
    {
        $sum = array_filter($this->columns, fn ($c) => in_array($c[1], ['money', 'int'], true));

        return $sum && $this->rows ? array_map(fn ($k) => array_sum(array_column($this->rows, $k)), array_combine(array_keys($sum), array_keys($sum))) : null;
    }

    public static function text(mixed $v, string $type): string
    {
        return match (true) {
            $v === null => '-',
            in_array($type, ['money', 'int', 'count'], true) => number_format($v, 0, ',', '.'),
            $type === 'date' => date('d/m/Y', strtotime($v)),
            $type === 'month' => date('m/Y', strtotime($v.'-01')),
            default => (string) $v,
        };
    }
}
