<?php

namespace Tests\Feature;

use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\CloseShiftAttachment;
use App\Models\DailyCloseShift;
use App\Services\PolicyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CloseShiftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2026-06-12 09:00');
    }

    private function recon(DailyCloseShift $r, string $item)
    {
        return $r->reconciliation()->where('item', $item)->first();
    }

    public function test_alur_lengkap_sampai_disetujui(): void
    {
        $m = $this->manager($this->kdmp());
        $this->policy(PolicyKind::AgrinasTransfer);
        $r = $this->submitted($m, $this->shift());
        $this->assertSame(ReportStatus::Submitted, $r->status);
        $this->assertContains('submitted', $m->notifications->pluck('data.kind'));

        $v = $this->asr();
        $this->decide($v, $r, 'approved', 'Sesuai bukti')->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(ReportStatus::Approved, $r->status);
        $row = $r->verifications()->first();
        $this->assertSame([$v->id, 'Sesuai bukti', '2026-06-12 09:00:00'], [$row->verified_by, $row->note, $row->verified_at->format('Y-m-d H:i:s')]);
        $this->assertContains('approved', $m->fresh()->notifications->pluck('data.kind'));
    }

    public function test_laporan_ganda_untuk_shift_yang_sama_ditolak(): void
    {
        $k = $this->kdmp();
        $s = $this->shift();
        $this->open($this->manager($k), $s);
        $this->actingAs($this->manager($k))->post('/laporan', ['operational_date' => '2026-06-10', 'shift_id' => $s->id])->assertSessionHasErrors('shift_id');
        $this->assertDatabaseCount('daily_close_shifts', 1);
    }

    public function test_total_omzet_harus_sama_dengan_rincian_pembayaran(): void
    {
        $m = $this->manager($this->kdmp());
        $r = $this->open($m, $this->shift());
        $this->put("/laporan/$r->id", $this->payload($r, ['gross_total' => 1000001]))->assertSessionHasNoErrors(); // draft tetap bisa disimpan
        $this->upload($m, $r);
        $this->post("/laporan/$r->id/kirim", ['lock_version' => $r->fresh()->lock_version])->assertSessionHasErrors('gross_total')->assertSessionDoesntHaveErrors('difference_note');
        $this->assertSame(ReportStatus::Draft, $r->fresh()->status);
    }

    public function test_bruto_dan_bersih_tidak_tercampur(): void
    {
        $r = $this->submitted($this->manager($this->kdmp()), $this->shift());
        $q = $this->recon($r, 'qris_settlement');
        // Biaya 900 bukan selisih: bruto dibandingkan dengan bruto.
        $this->assertSame([300000, 300000, 0, 900, 'match'], [$q->expected_amount, $q->actual_amount, $q->difference, $q->fee_amount, $q->status->value]);
        $this->assertSame(299100, $r->settlements()->where('channel', 'qris')->first()->net_amount);
    }

    public function test_tanpa_kebijakan_tidak_ada_kewajiban_transfer(): void
    {
        $r = $this->submitted($this->manager($this->kdmp()), $this->shift(), x: ['transfers' => []]);
        $t = $this->recon($r, 'agrinas_transfer');
        $this->assertNull($t->expected_amount);
        $this->assertSame('no_policy', $t->status->value);
    }

    public function test_kewajiban_mengikuti_kebijakan_dan_tenggatnya(): void
    {
        $this->policy(PolicyKind::AgrinasTransfer, ['base' => PolicyBase::NonCash, 'percent' => 33.33, 'retained_amount' => 1000, 'due_days' => 2]);
        $m = $this->manager($this->kdmp());
        $r = $this->submitted($m, $this->shift(), x: ['transfers' => []]);
        $t = $this->recon($r, 'agrinas_transfer');
        $this->assertSame(165650, $t->expected_amount); // 33,33% x 500.000 - 1.000
        $this->assertSame('waiting', $t->status->value);
        $this->assertSame('2026-06-12', $t->due_on->format('Y-m-d'));
        $this->decide($this->asr(), $r, 'approved')->assertSessionHasErrors('decision');

        $this->travelTo('2026-06-13 00:10');
        $this->artisan('close-shift:check-due')->assertSuccessful();
        $this->assertSame('difference', $t->fresh()->status->value);
        $this->assertContains('difference', $m->fresh()->notifications->pluck('data.kind'));
    }

    public function test_kebijakan_khusus_kdmp_dan_masa_berlaku(): void
    {
        $k = $this->kdmp();
        $general = $this->policy(PolicyKind::AgrinasTransfer);
        $own = $this->policy(PolicyKind::AgrinasTransfer, ['kdmp_id' => $k->id, 'percent' => 10, 'effective_from' => '2026-05-01', 'effective_to' => '2026-05-31']);
        $new = $this->policy(PolicyKind::AgrinasTransfer, ['percent' => 70, 'effective_from' => '2026-06-01']);
        $get = fn (string $d) => app(PolicyResolver::class)->for(PolicyKind::AgrinasTransfer, $k->id, $d)?->id;
        $this->assertSame([null, $general->id, $own->id, $own->id, $new->id], array_map($get, ['2025-12-31', '2026-04-30', '2026-05-01', '2026-05-31', '2026-06-01']));
    }

    public function test_selisih_wajib_dijelaskan(): void
    {
        $this->policy(PolicyKind::CashDeposit, ['base' => PolicyBase::Cash, 'percent' => 100, 'due_days' => 0, 'tolerance' => 500]);
        $m = $this->manager($this->kdmp());
        $r = $this->open($m, $this->shift());
        $short = [['amount' => 480000, 'deposited_at' => '2026-06-10T17:00', 'destination' => 'Bank', 'reference' => null]];
        $this->put("/laporan/$r->id", $this->payload($r, ['deposits' => $short]))->assertSessionHasNoErrors();
        $this->upload($m, $r);
        $this->post("/laporan/$r->id/kirim", ['lock_version' => $r->fresh()->lock_version])->assertSessionHasErrors('difference_note');
        $this->put("/laporan/$r->id", $this->payload($r, ['deposits' => $short, 'difference_note' => 'Kurang kembalian']))->assertSessionHasNoErrors();
        $this->post("/laporan/$r->id/kirim", ['lock_version' => $r->fresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(-20000, $this->recon($r, 'cash_deposit')->difference);
    }

    public function test_bukti_wajib_lengkap_sebelum_dikirim(): void
    {
        $m = $this->manager($this->kdmp());
        $r = $this->open($m, $this->shift());
        $this->put("/laporan/$r->id", $this->payload($r));
        $this->upload($m, $r, ['qris_proof', 'pos_close']);
        $this->post("/laporan/$r->id/kirim", ['lock_version' => $r->fresh()->lock_version])->assertSessionHasErrors('attachments');
    }

    public function test_settlement_susulan_setelah_dikirim(): void
    {
        $m = $this->manager($this->kdmp());
        $r = $this->submitted($m, $this->shift(), x: ['settlements' => []]);
        $this->assertSame('waiting', $this->recon($r, 'qris_settlement')->status->value);
        $this->decide($this->asr(), $r, 'approved')->assertSessionHasErrors('decision');
        $rows = $this->payload($r)['settlements'];
        $this->actingAs($m)->post("/laporan/$r->id/susulan", ['settlements' => $rows])->assertSessionHasNoErrors();
        $this->assertSame('match', $this->recon($r, 'qris_settlement')->status->value);
        $this->assertSame(1, $r->deposits()->count());
        $this->decide($this->asr(), $r, 'approved')->assertSessionHasNoErrors();
    }

    public function test_validasi_tipe_isi_dan_ukuran_berkas(): void
    {
        $m = $this->manager($this->kdmp());
        $r = $this->open($m, $this->shift());
        $send = fn ($f) => $this->post("/laporan/$r->id/bukti", ['type' => 'pos_close', 'file' => $f]);
        $send(UploadedFile::fake()->create('a.exe', 10, 'application/x-msdownload'))->assertSessionHasErrors('file');
        // Berkas asli (bukan tiruan) agar jenis isinya benar-benar diperiksa.
        $path = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($path, '<?php echo 1;');
        $send(new UploadedFile($path, 'palsu.png', 'image/png', null, true))->assertSessionHasErrors('file');
        $send(UploadedFile::fake()->image('foto.php'))->assertSessionHasErrors('file');
        $send(UploadedFile::fake()->image('besar.jpg')->size(6000))->assertSessionHasErrors('file');
        $send(UploadedFile::fake()->createWithContent('ok.pdf', "%PDF-1.4\n%%EOF"))->assertSessionHasNoErrors();
        $a = CloseShiftAttachment::sole();
        Storage::disk('local')->assertExists($a->path);
        $this->get("/bukti/$a->id")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_manajer_lain_tidak_bisa_mengakses_apa_pun(): void
    {
        $s = $this->shift();
        $r = $this->submitted($this->manager($this->kdmp('A')), $s);
        $file = $r->attachments()->first();
        $other = $this->manager($this->kdmp('B'));
        $this->actingAs($other);
        foreach (["/laporan/$r->id", "/laporan/$r->id/pdf", "/laporan/$r->id/ubah", "/bukti/$file->id", '/dashboard', '/pengaturan/kebijakan', '/rekap/omzet-kdmp/xlsx'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put("/laporan/$r->id", $this->payload($r))->assertForbidden();
        $this->post("/laporan/$r->id/susulan", ['settlements' => []])->assertForbidden();
        $this->post("/laporan/$r->id/bukti", ['type' => 'pos_close', 'file' => UploadedFile::fake()->image('x.png')])->assertForbidden();
        $this->post("/laporan/$r->id/verifikasi", ['decision' => 'approved', 'note' => 'xxx', 'lock_version' => 1])->assertForbidden();
        // Parameter kdmp_id milik orang lain diabaikan.
        $this->get("/laporan?kdmp_id=$r->kdmp_id&from=2026-06-01&to=2026-06-12")->assertInertia(fn ($p) => $p->where('reports.total', 0));
        $this->get("/rekap?report=metode-pembayaran&kdmp_id=$r->kdmp_id")->assertInertia(fn ($p) => $p->where('table.count', 0));
        auth()->logout();
        $this->get("/bukti/$file->id")->assertRedirect('/masuk');
    }

    public function test_draft_tidak_terlihat_asr_dan_verifikator_bukan_admin(): void
    {
        $r = $this->open($this->manager($this->kdmp()), $this->shift());
        $this->actingAs($this->asr())->get("/laporan/$r->id")->assertForbidden();
        $this->get('/pengaturan/pengguna')->assertForbidden();
        $this->get('/laporan/baru')->assertForbidden();
    }

    public function test_laporan_terverifikasi_terkunci_dan_hanya_dibuka_lewat_koreksi(): void
    {
        $m = $this->manager($this->kdmp());
        $v = $this->asr();
        $r = $this->submitted($m, $this->shift());
        $this->decide($v, $r, 'approved');
        $this->actingAs($m)->put("/laporan/$r->id", $this->payload($r, ['gross_total' => 5]))->assertForbidden();
        $this->post("/laporan/$r->id/bukti", ['type' => 'pos_close', 'file' => UploadedFile::fake()->image('x.png')])->assertForbidden();
        $this->decide($v, $r, 'revision')->assertForbidden();

        $this->actingAs($m)->post("/laporan/$r->id/koreksi", ['reason' => 'Nominal EDC salah ketik'])->assertSessionHasNoErrors();
        $this->post("/laporan/$r->id/koreksi", ['reason' => 'Permintaan kedua kali'])->assertSessionHasErrors('reason');
        $this->assertSame(ReportStatus::Approved, $r->fresh()->status);
        $c = $r->corrections()->sole();
        $this->post("/koreksi/$c->id", ['approve' => true, 'decision_note' => 'setuju'])->assertForbidden();
        $this->actingAs($v)->post("/koreksi/$c->id", ['approve' => true, 'decision_note' => 'Silakan perbaiki'])->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Revision, $r->fresh()->status);

        $this->actingAs($m)->put("/laporan/$r->id", $this->payload($r, ['gross_total' => 1100000, 'payments' => ['cash' => 500000, 'qris' => 300000, 'edc' => 300000, 'other' => 0], 'difference_note' => 'x']))->assertSessionHasNoErrors();
        $this->assertSame(1000000, $c->fresh()->snapshot['gross_total']);
        $log = AuditLog::where('action', 'laporan.disimpan')->latest('id')->first();
        $this->assertSame([1000000, 1100000], [$log->before['gross_total'], $log->after['gross_total']]);
    }

    public function test_versi_lama_ditolak(): void
    {
        $m = $this->manager($this->kdmp());
        $r = $this->submitted($m, $this->shift(), x: ['settlements' => []]);
        $seen = $r->lock_version;
        $this->actingAs($m)->post("/laporan/$r->id/susulan", ['settlements' => $this->payload($r)['settlements']]);
        $this->actingAs($this->asr())->post("/laporan/$r->id/verifikasi", ['decision' => 'approved', 'note' => 'cek', 'lock_version' => $seen])->assertSessionHasErrors('report');
        $this->assertSame(ReportStatus::Submitted, $r->fresh()->status);
    }

    public function test_jejak_audit_tidak_bisa_diubah(): void
    {
        $this->open($this->manager($this->kdmp()), $this->shift());
        $this->expectException(\LogicException::class);
        AuditLog::first()->update(['action' => 'x']);
    }

    public function test_keputusan_asr_wajib_catatan(): void
    {
        $r = $this->submitted($this->manager($this->kdmp()), $this->shift());
        $this->decide($this->asr(), $r, 'rejected', '')->assertSessionHasErrors('note');
        $this->decide($this->asr(), $r, 'rejected', 'Bukti palsu')->assertSessionHasNoErrors();
        $this->assertSame(ReportStatus::Rejected, $r->fresh()->status);
        $this->decide($this->asr(), $r, 'approved')->assertSessionHasErrors('decision');
        $this->decide($this->asr(), $r, 'revision')->assertSessionHasNoErrors();
    }
}
