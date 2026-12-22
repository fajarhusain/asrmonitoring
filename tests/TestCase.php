<?php

namespace Tests;

use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\Role;
use App\Models\DailyCloseShift;
use App\Models\FinancialPolicy;
use App\Models\Kdmp;
use App\Models\Kecamatan;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;

abstract class TestCase extends BaseTestCase
{
    protected function kdmp(string $code = 'K1', string $kecamatan = 'Juwana'): Kdmp
    {
        return Kdmp::create(['code' => $code, 'name' => "KDMP $code", 'kecamatan_id' => Kecamatan::firstOrCreate(['name' => $kecamatan])->id, 'reporting_since' => '2026-01-01']);
    }

    protected function manager(Kdmp $k): User
    {
        return User::factory()->create(['role' => Role::Manager, 'kdmp_id' => $k->id]);
    }

    protected function asr(Role $role = Role::AsrVerifier): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function shift(array $x = []): Shift
    {
        return Shift::create($x + ['name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '16:00', 'deadline_minutes' => 120, 'operating_days' => [1, 2, 3, 4, 5, 6, 7]]);
    }

    protected function policy(PolicyKind $kind, array $x = []): FinancialPolicy
    {
        return FinancialPolicy::create($x + ['kind' => $kind, 'base' => PolicyBase::GrossTotal, 'percent' => 50, 'due_days' => 1, 'tolerance' => 0, 'effective_from' => '2026-01-01', 'created_by' => $this->asr(Role::AsrAdmin)->id]);
    }

    protected function open(User $m, Shift $s, string $date = '2026-06-10'): DailyCloseShift
    {
        $this->actingAs($m)->post('/laporan', ['operational_date' => $date, 'shift_id' => $s->id])->assertSessionHasNoErrors()->assertRedirect();

        return DailyCloseShift::where('kdmp_id', $m->kdmp_id)->whereDate('operational_date', $date)->where('shift_id', $s->id)->firstOrFail();
    }

    /** Omzet 1.000.000 = tunai 500.000 + QRIS 300.000 + EDC 200.000, semua lunas dan cocok. */
    protected function payload(DailyCloseShift $r, array $x = []): array
    {
        $d = $r->operational_date->format('Y-m-d');

        return array_replace([
            'lock_version' => $r->fresh()->lock_version, 'opened_at' => "{$d}T08:00", 'closed_at' => "{$d}T16:00", 'gross_total' => 1000000,
            'payments' => ['cash' => 500000, 'qris' => 300000, 'edc' => 200000, 'other' => 0],
            'deposits' => [['amount' => 500000, 'deposited_at' => "{$d}T17:00", 'destination' => 'Bank', 'reference' => 'S1']],
            'transfers' => [['amount' => 500000, 'reference' => 'TRX1', 'transferred_at' => "{$d}T17:30"]],
            'settlements' => [
                ['channel' => 'qris', 'gross_amount' => 300000, 'fee_amount' => 900, 'settled_on' => $d, 'reference' => null],
                ['channel' => 'edc', 'gross_amount' => 200000, 'fee_amount' => 1400, 'settled_on' => $d, 'reference' => null],
            ],
        ], $x);
    }

    protected function upload(User $m, DailyCloseShift $r, array $types = ['qris_proof', 'qris_settlement', 'edc_settlement', 'cash_deposit', 'agrinas_transfer', 'pos_close']): void
    {
        foreach ($types as $t) {
            $this->actingAs($m)->post("/laporan/$r->id/bukti", ['type' => $t, 'file' => UploadedFile::fake()->image("$t.png")])->assertSessionHasNoErrors();
        }
    }

    protected function submitted(User $m, Shift $s, string $date = '2026-06-10', array $x = []): DailyCloseShift
    {
        $r = $this->open($m, $s, $date);
        $this->actingAs($m)->put("/laporan/$r->id", $this->payload($r, $x))->assertSessionHasNoErrors();
        $this->upload($m, $r);
        $this->actingAs($m)->post("/laporan/$r->id/kirim", ['lock_version' => $r->fresh()->lock_version])->assertSessionHasNoErrors();

        return $r->fresh();
    }

    protected function decide(User $v, DailyCloseShift $r, string $decision, string $note = 'Catatan pemeriksaan')
    {
        return $this->actingAs($v)->post("/laporan/$r->id/verifikasi", ['decision' => $decision, 'note' => $note, 'lock_version' => $r->fresh()->lock_version]);
    }
}
