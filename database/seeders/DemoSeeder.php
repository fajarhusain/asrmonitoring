<?php

namespace Database\Seeders;

use App\Enums\AttachmentType;
use App\Enums\DepositDestination;
use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\FinancialPolicy;
use App\Models\Kdmp;
use App\Models\Kecamatan;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\CloseShiftService;
use App\Services\VerificationService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * DATA CONTOH untuk mencoba aplikasi di komputer pengembang. Semua nama KDMP memakai awalan "CONTOH"
 * dan angkanya acak. Seeder ini menolak berjalan di produksi atau di database yang sudah berisi KDMP.
 * Jalankan: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(CloseShiftService $reports, AttachmentService $files, VerificationService $verification): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('DemoSeeder hanya boleh dijalankan di lingkungan lokal dengan database kosong.');
        }
        $places = [
            ['kecamatan' => 'Juwana', 'village' => 'Growong Lor'],
            ['kecamatan' => 'Tayu', 'village' => 'Pakis'],
            ['kecamatan' => 'Kayen', 'village' => 'Jimbaran'],
            ['kecamatan' => 'Pati', 'village' => 'Gajahmati'],
            ['kecamatan' => 'Winong', 'village' => 'Winong'],
            ['kecamatan' => 'Trangkil', 'village' => 'Pasucen'],
            ['kecamatan' => 'Sukolilo', 'village' => 'Prawoto'],
            ['kecamatan' => 'Gembong', 'village' => 'Bermi'],
        ];
        if (Kdmp::exists()) {
            $samples = Kdmp::where('code', 'like', 'CONTOH-%')->get();
            if ($samples->count() !== Kdmp::count()) {
                throw new \RuntimeException('DemoSeeder hanya boleh dijalankan di lingkungan lokal dengan database kosong atau data CONTOH.');
            }
            foreach ($places as $i => $place) {
                Kdmp::where('code', 'CONTOH-'.($i + 1))->update([
                    'name' => 'CONTOH KDMP Desa '.$place['village'],
                    'village' => $place['village'],
                ]);
            }
            \Illuminate\Support\Facades\DB::table('daily_cash_deposits')
                ->whereIn('daily_close_shift_id', Kdmp::where('code', 'like', 'CONTOH-%')->select('daily_close_shifts.id')->join('daily_close_shifts', 'daily_close_shifts.kdmp_id', '=', 'kdmps.id'))
                ->update(['destination' => DepositDestination::Bni->value]);
            \Illuminate\Support\Facades\DB::table('agrinas_transfers')
                ->whereIn('daily_close_shift_id', Kdmp::where('code', 'like', 'CONTOH-%')->select('daily_close_shifts.id')->join('daily_close_shifts', 'daily_close_shifts.kdmp_id', '=', 'kdmps.id'))
                ->update(['destination' => DepositDestination::Bni->value]);

            return;
        }
        $this->call(DatabaseSeeder::class);
        mt_srand(7);
        $user = fn (string $name, string $email, Role $role, ?int $kdmp = null) => User::create(['name' => $name, 'email' => $email, 'password' => 'password123', 'role' => $role, 'kdmp_id' => $kdmp]);
        $admin = $user('Admin Contoh', 'admin@contoh.test', Role::AsrAdmin);
        $verifier = $user('Verifikator Contoh', 'verifikator@contoh.test', Role::AsrVerifier);
        $admin->kecamatans()->sync(Kecamatan::pluck('id'));
        $verifier->kecamatans()->sync(Kecamatan::pluck('id'));
        $shift = Shift::create(['name' => 'Shift Harian', 'start_time' => '08:00', 'end_time' => '16:00', 'deadline_minutes' => 240, 'operating_days' => [1, 2, 3, 4, 5, 6, 7]]);

        $from = today()->subDays(60);
        $policy = fn (PolicyKind $k, array $x) => FinancialPolicy::create($x + ['kind' => $k, 'tolerance' => 1000, 'effective_from' => $from, 'legal_basis' => 'CONTOH, bukan kebijakan resmi', 'created_by' => $admin->id]);
        $policy(PolicyKind::CashDeposit, ['base' => PolicyBase::Cash, 'percent' => 100, 'retained_amount' => 200000, 'due_days' => 1]);
        $policy(PolicyKind::AgrinasTransfer, ['base' => PolicyBase::GrossTotal, 'percent' => 60, 'due_days' => 1]);
        $policy(PolicyKind::QrisSettlement, ['due_days' => 1]);
        $policy(PolicyKind::EdcSettlement, ['due_days' => 2]);

        foreach ($places as $i => $place) {
            $n = $i + 1;
            $kdmp = Kdmp::create(['code' => "CONTOH-$n", 'name' => 'CONTOH KDMP Desa '.$place['village'], 'village' => $place['village'], 'kecamatan_id' => Kecamatan::firstWhere('name', $place['kecamatan'])->id, 'reporting_since' => today()->subDays(45)]);
            $manager = $user("Manajer Contoh $n", "manajer$n@contoh.test", Role::Manager, $kdmp->id)->load('kdmp');
            for ($d = 45; $d >= 0; $d--) {
                $day = today()->subDays($d);
                if (now()->lt($shift->endsAt($day->format('Y-m-d'))) || mt_rand(1, 100) <= 4 || ($d <= 1 && $i % 3 === 2)) {
                    continue;
                }
                $this->report($reports, $files, $verification, $manager, $verifier, $shift, $day->format('Y-m-d'), $d, $i);
            }
        }
    }

    private function report($reports, $files, $verification, User $m, User $verifier, Shift $shift, string $date, int $age, int $i): void
    {
        $r = $reports->open($m, $date, $shift->id);
        $k = 1 + $i / 10;
        [$cash, $qris, $edc] = [mt_rand(1500, 4200) * 1000 * $k, mt_rand(600, 2400) * 1000 * $k, mt_rand(200, 1300) * 1000 * $k];
        [$cash, $qris, $edc] = array_map(fn ($v) => (int) (round($v / 500) * 500), [$cash, $qris, $edc]);
        $total = $cash + $qris + $edc;
        $short = mt_rand(1, 100) <= 10 ? mt_rand(5, 60) * 1000 : 0;
        $next = min(now()->format('Y-m-d\TH:i'), date('Y-m-d\T09:30', strtotime("$date +1 day")));
        $ref = strtoupper(substr(md5("$date$i"), 0, 10));
        $settled = $age >= 1;
        $reports->save($r, [
            'lock_version' => $r->lock_version, 'opened_at' => "{$date}T08:00", 'closed_at' => "{$date}T16:00", 'gross_total' => $total,
            'payments' => ['cash' => $cash, 'qris' => $qris, 'edc' => $edc, 'other' => 0],
            'difference_note' => $short ? 'CONTOH: selisih uang kembalian, sedang ditelusuri.' : null,
            'deposits' => [['amount' => $cash - 200000 - $short, 'deposited_at' => $next, 'destination' => DepositDestination::Bni->value, 'reference' => "S$ref"]],
            'transfers' => $settled ? [['amount' => intdiv($total * 60, 100), 'destination' => DepositDestination::Bni->value, 'reference' => "T$ref", 'transferred_at' => $next]] : [],
            'settlements' => $settled ? [
                ['channel' => 'qris', 'gross_amount' => $qris, 'fee_amount' => intdiv($qris * 3, 1000), 'settled_on' => substr($next, 0, 10), 'reference' => "Q$ref"],
                ['channel' => 'edc', 'gross_amount' => $edc, 'fee_amount' => intdiv($edc * 7, 1000), 'settled_on' => substr($next, 0, 10), 'reference' => "E$ref"],
            ] : [],
        ], $m);
        $types = $settled ? AttachmentType::cases() : [AttachmentType::QrisProof, AttachmentType::CashDeposit, AttachmentType::PosClose];
        foreach ($types as $t) {
            $files->add($r, $t, UploadedFile::fake()->image("contoh-{$t->value}-$date-$i.png", 60 + $i * 2 + $age, 40 + $age), $m);
        }
        $r = $reports->submit($r, $r->fresh()->lock_version, $m);
        if ($age > 3) {
            $verification->decide($r, ReportStatus::Approved, 'CONTOH: sesuai bukti.', $r->lock_version, $verifier);
        } elseif ($age === 3 && $i % 4 === 1) {
            $verification->decide($r, ReportStatus::Revision, 'CONTOH: foto bukti setoran kurang jelas, unggah ulang.', $r->lock_version, $verifier);
        }
    }
}
