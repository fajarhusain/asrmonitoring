<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $t->title }}</title>
<style>
@page { margin: 34px 36px 44px; }
body { font-size: 8px; color: #191919; }
h1 { font-size: 14px; margin: 0 0 3px; }
p { margin: 0 0 2px; color: #555; }
table { width: 100%; border-collapse: collapse; margin-top: 10px; }
th { background: #1f5f3f; color: #fff; text-align: left; padding: 4px; }
td { padding: 3px 4px; border-bottom: 1px solid #ddd; vertical-align: top; }
.n { text-align: right; white-space: nowrap; }
tfoot td { font-weight: bold; border-top: 1px solid #191919; }
thead { display: table-header-group; } tfoot { display: table-row-group; }
</style></head><body>
<h1>{{ $t->title }}</h1>
<p>{{ $t->subtitle }}</p>
<p>Dicetak {{ now()->format('d/m/Y H:i') }}. Nominal dalam rupiah.</p>
@php($isNum = fn ($type) => in_array($type, ['money', 'int', 'count']))
<table>
<thead><tr>@foreach ($t->columns as [$label, $type])<th class="{{ $isNum($type) ? 'n' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@forelse ($t->rows as $r)
<tr>@foreach ($t->columns as $k => [, $type])<td class="{{ $isNum($type) ? 'n' : '' }}">{{ \App\Support\ReportTable::text($r[$k], $type) }}</td>@endforeach</tr>
@empty
<tr><td colspan="{{ count($t->columns) }}">Tidak ada data pada periode ini.</td></tr>
@endforelse
</tbody>
@if ($totals = $t->totals())
<tfoot><tr>@foreach ($t->columns as $k => [, $type])<td class="{{ $isNum($type) ? 'n' : '' }}">{{ isset($totals[$k]) ? \App\Support\ReportTable::text($totals[$k], 'money') : ($loop->first ? 'Total' : '') }}</td>@endforeach</tr></tfoot>
@endif
</table></body></html>
