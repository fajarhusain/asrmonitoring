<?php

namespace Tests\Feature;

use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\Role;
use App\Models\Kdmp;
use App\Models\User;
use App\Services\ReportBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2026-06-12 17:00');
    }

    public function test_angka_dashboard_dan_filter(): void
    {
        $s = $this->shift();
        [$a, $b, $c] = [$this->kdmp('A', 'Juwana'), $this->kdmp('B', 'Tayu'), $this->kdmp('C', 'Tayu')];
        $ra = $this->submitted($this->manager($a), $s, '2026-06-11');
        $this->submitted($this->manager($b), $s, '2026-06-11', ['transfers' => [['amount' => 300000, 'reference' => 'TB', 'transferred_at' => '2026-06-11T18:00']]]);
        $this->open($this->manager($c), $s, '2026-06-11'); // draft: belum melapor
        $v = $this->asr();
        $this->decide($v, $ra, 'approved');

        $this->actingAs($v)->get('/dashboard?from=2026-06-11&to=2026-06-11')->assertInertia(fn ($p) => $p->component('Asr/Dashboard')
            ->where('compliance.total', 3)->where('compliance.complete', 2)->where('compliance.missing', 1)
            ->where('statusCounts.submitted', 1)->where('statusCounts.approved', 1)
            ->where('totals.gross_total', 2000000)->where('totals.cash', 1000000)->where('totals.qris', 600000)->where('totals.edc', 400000)
            ->where('totals.deposited', 1000000)->where('totals.transferred', 800000)
            ->where('totals.qris_net', 598200)->where('totals.edc_net', 397200)
            ->has('trend.daily', 30)->has('trend.weekly', 12)->has('trend.monthly', 12)
            ->where('trend.daily.29.total', 2000000)->where('trend.monthly.11.total', 2000000));
        $tayu = $b->kecamatan_id;
        $this->get("/dashboard?from=2026-06-11&to=2026-06-11&kecamatan_id=$tayu")->assertInertia(fn ($p) => $p->where('compliance.total', 2)->where('totals.gross_total', 1000000));
        $this->get('/dashboard?from=2026-06-11&to=2026-06-11&status=approved')->assertInertia(fn ($p) => $p->where('totals.reports', 1));
        $this->get('/dashboard?from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('from');
    }

    public function test_shift_belum_selesai_tidak_dihitung_terlambat(): void
    {
        $this->shift();
        $this->shift(['name' => 'Malam', 'start_time' => '16:00', 'end_time' => '00:30']);
        $this->kdmp();
        $this->actingAs($this->asr())->get('/dashboard')->assertInertia(fn ($p) => $p->where('compliance.missingSlots', 1));
    }

    public function test_semua_rekap_excel_dan_pdf(): void
    {
        $s = $this->shift();
        $k = $this->kdmp();
        $k->update(['name' => '=1+1 KDMP']);
        $this->policy(PolicyKind::CashDeposit, ['base' => PolicyBase::Cash, 'percent' => 100, 'due_days' => 0]);
        $m = $this->manager($k);
        $r = $this->submitted($m, $s, x: ['deposits' => [['amount' => 400000, 'deposited_at' => '2026-06-10T17:00', 'destination' => 'B', 'reference' => null]], 'difference_note' => 'kurang']);
        $r2 = $this->submitted($m, $s, '2026-06-11');
        $this->decide($this->asr(), $r2, 'revision', 'Foto buram');
        $this->actingAs($this->asr());
        $q = '?from=2026-06-01&to=2026-06-12';
        foreach (array_keys(ReportBuilder::REPORTS) as $key) {
            $pdf = $this->get("/rekap/$key/pdf$q")->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
            $x = $this->get("/rekap/$key/xlsx$q")->assertOk();
            $rows = $this->readXlsx($x->baseResponse->getFile()->getPathname());
            $this->assertSame(ReportBuilder::REPORTS[$key], $rows[0][0]);
            $this->assertGreaterThan(5, count($rows), "$key kosong");
            $data[$key] = $rows;
        }
        $this->assertSame('=1+1 KDMP', $data['omzet-kdmp'][5][2]);
        $this->assertEquals(1000000, end($data['omzet-harian'])[7]); // hanya laporan yang dihitung
        $this->assertEquals(-100000, $data['selisih'][5][7]);
        $this->assertContains('Foto buram', $data['perlu-revisi'][5]);
        $this->assertCount(5 + 10 + 0, $data['belum-masuk']); // 1-9 dan 12 Juni
        $this->actingAs($m)->get("/laporan/$r->id/pdf")->assertOk();
    }

    private function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $out = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $out[] = $row->toArray();
            }
        }
        $reader->close();

        // Baris kosong pemisah tidak dikembalikan oleh pembaca; dikembalikan di sini agar indeks tetap.
        if (count($out[3] ?? []) > 1) {
            array_splice($out, 3, 0, [[]]);
        }

        return $out;
    }

    public function test_pengingat_dikirim_sekali(): void
    {
        $this->shift();
        $m = $this->manager($this->kdmp());
        $m->kdmp->update(['reporting_since' => '2026-06-12']);
        $this->travelTo('2026-06-12 15:00');
        $this->artisan('close-shift:remind');
        $this->assertSame(0, $m->notifications()->count());
        $this->travelTo('2026-06-12 15:40');
        $this->artisan('close-shift:remind');
        $this->artisan('close-shift:remind');
        $this->assertSame(['reminder'], $m->notifications()->get()->pluck('data.kind')->all());
        $this->travelTo('2026-06-12 18:05');
        $this->artisan('close-shift:remind');
        $this->artisan('close-shift:remind');
        $this->assertEqualsCanonicalizing(['reminder', 'late'], $m->notifications()->get()->pluck('data.kind')->all());
    }

    public function test_pengaturan_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->asr(Role::AsrAdmin));
        $this->post('/pengaturan/shift', ['name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '15:00', 'deadline_minutes' => 60, 'operating_days' => [1, 2], 'is_active' => true])->assertSessionHasNoErrors();
        $csv = fn ($body) => ['file' => UploadedFile::fake()->createWithContent('k.csv', "kode;nama;desa;kecamatan;mulai_lapor\n$body")];
        $this->post('/pengaturan/kdmp/impor', $csv("01;KDMP Satu;Satu;Juwana;2026-01-01\n02;KDMP Dua;Dua;Semarang;2026-01-01"))->assertSessionHasErrors('file');
        $this->assertSame(0, Kdmp::count());
        $this->post('/pengaturan/kdmp/impor', $csv("01;KDMP Satu;Satu;juwana;2026-01-01\n"))->assertSessionHasNoErrors();
        $id = Kdmp::sole()->id;
        $this->post('/pengaturan/pengguna', ['name' => 'M', 'email' => 'm@x.id', 'role' => 'manajer_kdmp', 'kdmp_id' => null, 'is_active' => true])->assertSessionHasErrors('kdmp_id');
        $this->post('/pengaturan/pengguna', ['name' => 'M', 'email' => 'm@x.id', 'role' => 'manajer_kdmp', 'kdmp_id' => $id, 'is_active' => true])->assertSessionHasNoErrors();
        $secret = session('secret');
        $u = User::firstWhere('email', 'm@x.id');
        $this->assertTrue($u->must_change_password);
        $this->post('/pengaturan/kebijakan', ['kind' => 'agrinas_transfer', 'due_days' => 1, 'tolerance' => 0, 'effective_from' => '2026-01-01'])->assertSessionHasErrors(['base', 'percent']);
        $this->post('/pengaturan/kebijakan', ['kind' => 'agrinas_transfer', 'base' => 'gross_total', 'percent' => 25.5, 'due_days' => 1, 'tolerance' => 0, 'effective_from' => '2026-01-01'])->assertSessionHasNoErrors();
        foreach (['kebijakan', 'shift', 'kdmp', 'pengguna', 'audit'] as $p) {
            $this->get("/pengaturan/$p")->assertOk();
        }

        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'm@x.id', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post('/masuk', $secret)->assertSessionHasNoErrors();
        $this->get('/beranda')->assertRedirect('/kata-sandi');
        $this->put('/kata-sandi', ['current_password' => $secret['password'], 'password' => 'sandibaru2026', 'password_confirmation' => 'sandibaru2026'])->assertSessionHasNoErrors();
        $this->get('/beranda')->assertOk();
        $u->fresh()->update(['is_active' => false]);
        auth()->forgetGuards();
        $this->get('/beranda')->assertRedirect('/masuk');
    }

    public function test_kebijakan_baru_menghitung_ulang_laporan_yang_belum_terverifikasi_saja(): void
    {
        $s = $this->shift();
        $m = $this->manager($this->kdmp());
        $done = $this->submitted($m, $s);
        $this->decide($this->asr(), $done, 'approved');
        $open = $this->submitted($m, $s, '2026-06-11');
        $this->actingAs($this->asr(Role::AsrAdmin))->post('/pengaturan/kebijakan', ['kind' => 'agrinas_transfer', 'base' => 'gross_total', 'percent' => 40, 'due_days' => 1, 'tolerance' => 0, 'effective_from' => '2026-06-01'])->assertSessionHasNoErrors();
        $expected = fn ($r) => $r->reconciliation()->where('item', 'agrinas_transfer')->value('expected_amount');
        $this->assertNull($expected($done));
        $this->assertSame(400000, (int) $expected($open));
    }
}
