<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Kdmp;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportManagerUsers extends Command
{
    protected $signature = 'asr:import-manager-users {file : CSV dengan kolom kode,nama,desa,kecamatan,mulai_lapor}';

    protected $description = 'Buat akun Manajer KDMP untuk setiap KDMP pada CSV';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('File CSV tidak ditemukan atau tidak dapat dibaca.');

            return self::FAILURE;
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path));
        $lines = array_values(array_filter(preg_split('/\R/', $contents), fn ($line) => trim($line) !== ''));
        $rows = array_map(fn ($line) => array_map('trim', str_getcsv($line)), $lines);
        if (array_map('strtolower', array_shift($rows) ?? []) !== ['kode', 'nama', 'desa', 'kecamatan', 'mulai_lapor']) {
            $this->error('Judul kolom CSV harus: kode,nama,desa,kecamatan,mulai_lapor.');

            return self::FAILURE;
        }

        $plans = [];
        $errors = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            if (count($row) !== 5) {
                $errors[] = "Baris $line: jumlah kolom tidak sesuai.";

                continue;
            }
            [$code, $name, $village, $district] = $row;
            if ($code === '' || $name === '' || $village === '' || $district === '') {
                $errors[] = "Baris $line: kode, nama, desa, dan kecamatan wajib diisi.";

                continue;
            }
            if (isset($seen[$code])) {
                $errors[] = "Baris $line: kode $code muncul lebih dari sekali.";

                continue;
            }
            $seen[$code] = true;
            $kdmp = Kdmp::with('kecamatan')->where('code', $code)->first();
            if (! $kdmp) {
                $errors[] = "Baris $line: KDMP $code belum ada di database.";

                continue;
            }
            if ($kdmp->name !== $name || $kdmp->village !== $village || $kdmp->kecamatan->name !== $district) {
                $errors[] = "Baris $line: data KDMP $code berbeda dari database (nama/desa/kecamatan).";

                continue;
            }
            if ($kdmp->users()->where('role', Role::Manager->value)->exists()) {
                continue;
            }

            $email = "manajer.$code@kdmp.test";
            if (User::where('email', $email)->exists()) {
                $errors[] = "Baris $line: email akun $email sudah digunakan.";

                continue;
            }
            $plans[] = ['kdmp' => $kdmp, 'name' => "Manajer $village", 'email' => $email, 'password' => Str::password(16, symbols: false)];
        }

        if ($errors) {
            $this->error(implode(PHP_EOL, array_slice($errors, 0, 12)));
            if (count($errors) > 12) {
                $this->error('Dan '.(count($errors) - 12).' masalah lainnya. Tidak ada akun yang dibuat.');
            }

            return self::FAILURE;
        }

        if (! $plans) {
            $this->info('Semua KDMP pada CSV sudah memiliki akun manajer. Tidak ada akun baru dibuat.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plans) {
            foreach ($plans as $plan) {
                $plan['kdmp']->users()->create([
                    'name' => $plan['name'], 'email' => $plan['email'], 'password' => $plan['password'],
                    'role' => Role::Manager, 'is_active' => true, 'must_change_password' => true,
                ]);
            }
        });

        $directory = storage_path('app/private');
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
        $credentialsPath = $directory.'/manager-accounts-'.now()->format('Ymd-His').'.csv';
        $handle = fopen($credentialsPath, 'w');
        fputcsv($handle, ['kode_kdmp', 'nama_kdmp', 'desa', 'kecamatan', 'nama_manajer', 'email_login', 'sandi_sementara']);
        foreach ($plans as $plan) {
            fputcsv($handle, [$plan['kdmp']->code, $plan['kdmp']->name, $plan['kdmp']->village, $plan['kdmp']->kecamatan->name, $plan['name'], $plan['email'], $plan['password']]);
        }
        fclose($handle);

        $this->info(count($plans).' akun manajer dibuat. Sandi sementara ada di file: '.$credentialsPath);
        $this->warn('Setiap akun wajib mengganti sandi saat pertama masuk. Email .test adalah nama login sementara; ubah ke email asli sebelum distribusi.');

        return self::SUCCESS;
    }
}
