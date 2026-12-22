<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Laporan close shift</title>
<style>
@page { margin: 36px 40px 44px; }
body { font-size: 9px; color: #191919; }
h1 { font-size: 15px; margin: 0 0 3px; } h2 { font-size: 10.5px; margin: 14px 0 4px; }
p { margin: 0 0 2px; }
table { width: 100%; border-collapse: collapse; }
th { background: #eef3f0; text-align: left; } th, td { padding: 4px; border-bottom: 1px solid #ddd; vertical-align: top; }
.n { text-align: right; white-space: nowrap; } .k { width: 30%; color: #555; }
.evidence { margin: 0 0 10px; page-break-inside: avoid; }
.evidence img { display: block; max-width: 480px; max-height: 590px; margin: 4px 0 0; }
</style></head><body>
@php($rp = fn ($v) => $v === null ? '-' : number_format($v, 0, ',', '.'))
<h1>Laporan close shift {{ $r->kdmp->name }}</h1>
<p>Kecamatan {{ $r->kdmp->kecamatan->name }}. Dicetak {{ now()->format('d/m/Y H:i') }}. Nominal dalam rupiah.</p>
<h2>Ringkasan</h2>
<table>
<tr><td class="k">Tanggal operasional</td><td>{{ $r->operational_date->format('d/m/Y') }}, {{ $r->shift->name }}</td></tr>
<tr><td class="k">Mulai dan tutup</td><td>{{ $r->opened_at?->format('d/m/Y H:i') ?? '-' }} s.d. {{ $r->closed_at?->format('d/m/Y H:i') ?? '-' }}</td></tr>
<tr><td class="k">Status</td><td>{{ $r->status->label() }}@if ($r->verified_at), {{ $r->verifier->name }}, {{ $r->verified_at->format('d/m/Y H:i') }}@endif</td></tr>
<tr><td class="k">Dikirim</td><td>{{ $r->submitted_at ? $r->submitter->name.', '.$r->submitted_at->format('d/m/Y H:i') : '-' }}</td></tr>
</table>
<h2>Omzet bruto</h2>
<table>
@foreach ($r->payments as $p)<tr><td class="k">{{ $p->method->label() }}{{ $p->description ? ' ('.$p->description.')' : '' }}</td><td class="n">{{ $rp($p->gross_amount) }}</td></tr>@endforeach
<tr><td class="k"><b>Total omzet</b></td><td class="n"><b>{{ $rp($r->gross_total) }}</b></td></tr>
</table>
@if ($r->deposits->isNotEmpty())<h2>Setoran tunai</h2><table><tr><th>Waktu</th><th>Tujuan</th><th>Referensi</th><th class="n">Nominal</th></tr>
@foreach ($r->deposits as $d)<tr><td>{{ $d->deposited_at->format('d/m/Y H:i') }}</td><td>{{ $d->destination }}</td><td>{{ $d->reference ?? '-' }}</td><td class="n">{{ $rp($d->amount) }}</td></tr>@endforeach</table>@endif
@if ($r->transfers->isNotEmpty())<h2>Transfer ke Agrinas</h2><table><tr><th>Waktu</th><th>Tujuan</th><th>No. referensi</th><th class="n">Nominal</th></tr>
@foreach ($r->transfers as $d)<tr><td>{{ $d->transferred_at->format('d/m/Y H:i') }}</td><td>{{ $d->destination }}</td><td>{{ $d->reference }}</td><td class="n">{{ $rp($d->amount) }}</td></tr>@endforeach</table>@endif
@if ($r->settlements->isNotEmpty())<h2>Settlement</h2><table><tr><th>Tanggal cair</th><th>Kanal</th><th>Referensi</th><th class="n">Bruto</th><th class="n">Biaya</th><th class="n">Bersih</th></tr>
@foreach ($r->settlements as $d)<tr><td>{{ $d->settled_on->format('d/m/Y') }}</td><td>{{ strtoupper($d->channel) }}</td><td>{{ $d->reference ?? '-' }}</td><td class="n">{{ $rp($d->gross_amount) }}</td><td class="n">{{ $rp($d->fee_amount) }}</td><td class="n">{{ $rp($d->net_amount) }}</td></tr>@endforeach</table>@endif
<h2>Pemeriksaan selisih</h2>
<table><tr><th>Pemeriksaan</th><th class="n">Seharusnya</th><th class="n">Aktual</th><th class="n">Selisih</th><th>Status</th></tr>
@foreach ($r->reconciliation as $c)<tr><td>{{ $c->item->label() }}</td><td class="n">{{ $rp($c->expected_amount) }}</td><td class="n">{{ $rp($c->actual_amount) }}</td><td class="n">{{ $rp($c->difference) }}</td><td>{{ $c->status->label() }}</td></tr>@endforeach</table>
@if ($r->difference_note)<h2>Catatan selisih</h2><p>{{ $r->difference_note }}</p>@endif
@if ($r->notes)<h2>Keterangan tambahan</h2><p>{{ $r->notes }}</p>@endif
<h2>Bukti terlampir</h2>
@forelse ($r->attachments as $a)
<div class="evidence"><p>{{ $a->type->label() }}: {{ $a->original_name }}</p>
@if (!empty($attachmentImages[$a->id]))<img src="{{ $attachmentImages[$a->id] }}" alt="{{ $a->type->label() }} - {{ $a->original_name }}">@endif
</div>
@empty<p>Belum ada.</p>@endforelse
@if ($r->verifications->isNotEmpty())<h2>Riwayat verifikasi</h2><table>
@foreach ($r->verifications as $v)<tr><td>{{ $v->verified_at->format('d/m/Y H:i') }}</td><td>{{ $v->verifier->name }}</td><td>{{ \App\Enums\ReportStatus::from($v->decision)->label() }}</td><td>{{ $v->note }}</td></tr>@endforeach</table>@endif
</body></html>
