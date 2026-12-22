<?php

namespace Database\Seeders;

use App\Models\Kecamatan;
use Illuminate\Database\Seeder;

/** Hanya data acuan. Tidak ada KDMP, pengguna, kebijakan, atau transaksi contoh di sini. */
class DatabaseSeeder extends Seeder
{
    public const KECAMATAN = ['Batangan', 'Cluwak', 'Dukuhseti', 'Gabus', 'Gembong', 'Gunungwungkal', 'Jaken', 'Jakenan', 'Juwana', 'Kayen', 'Margorejo',
        'Margoyoso', 'Pati', 'Pucakwangi', 'Sukolilo', 'Tambakromo', 'Tayu', 'Tlogowungu', 'Trangkil', 'Wedarijaksa', 'Winong'];

    public function run(): void
    {
        foreach (self::KECAMATAN as $name) {
            Kecamatan::firstOrCreate(['name' => $name]);
        }
    }
}
