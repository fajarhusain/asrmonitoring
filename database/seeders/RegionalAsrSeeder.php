<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Kecamatan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Accounts ASR area for the South and North Pati territories. */
class RegionalAsrSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Seeder akun ASR wilayah hanya boleh dijalankan di lingkungan lokal/testing.');
        }
        $this->call(DatabaseSeeder::class);

        $areas = [
            ['name' => 'ASR Selatan', 'email' => 'asrselatan@gmail.com', 'kecamatans' => ['Sukolilo', 'Kayen', 'Tambakromo', 'Winong', 'Pucakwangi', 'Gabus']],
            ['name' => 'ASR Utara', 'email' => 'asrutara@gmail.com', 'kecamatans' => ['Dukuhseti', 'Tayu', 'Cluwak', 'Gunungwungkal', 'Margoyoso', 'Trangkil', 'Wedarijaksa']],
        ];

        foreach ($areas as $area) {
            $user = User::firstOrNew(['email' => $area['email']]);
            $temporary = null;
            if (! $user->exists || $user->kecamatans()->count() === 0) {
                $temporary = Str::password(14, symbols: false);
                $user->password = $temporary;
                $user->must_change_password = true;
            }
            $user->name = $area['name'];
            $user->role = Role::AsrArea;
            $user->kdmp_id = null;
            $user->is_active = true;
            $user->save();

            $ids = Kecamatan::whereIn('name', $area['kecamatans'])->pluck('id');
            if ($ids->count() !== count($area['kecamatans'])) {
                throw new \RuntimeException('Daftar kecamatan ASR tidak lengkap. Jalankan DatabaseSeeder terlebih dahulu.');
            }
            $user->kecamatans()->sync($ids);
            if ($temporary) {
                $this->command?->info("Akun {$user->email}; sandi sementara: $temporary");
            } else {
                $this->command?->info("Akun {$user->email} diperbarui; sandi lama dipertahankan.");
            }
        }
    }
}
