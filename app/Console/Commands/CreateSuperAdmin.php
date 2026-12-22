<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateSuperAdmin extends Command
{
    protected $signature = 'asr:create-superadmin';

    protected $description = 'Buat akun superadmin dengan akses penuh';

    public function handle(): int
    {
        $data = ['name' => $this->ask('Nama'), 'email' => $this->ask('Email')];
        $validator = Validator::make($data, ['name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:150', 'unique:users,email']]);
        if ($validator->fails()) {
            collect($validator->errors()->all())->each(fn ($error) => $this->error($error));

            return self::FAILURE;
        }

        $password = Str::password(18, symbols: false);
        User::create($data + ['password' => $password, 'role' => Role::SuperAdmin, 'is_active' => true, 'must_change_password' => true]);
        $this->info('Akun superadmin dibuat. Kata sandi sementara wajib diganti saat login pertama.');
        $this->line('Email: '.$data['email']);
        $this->line('Kata sandi sementara: '.$password);

        return self::SUCCESS;
    }
}
