<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'asr:create-admin';

    protected $description = 'Buat akun Admin ASR pertama';

    public function handle(): int
    {
        $data = ['name' => $this->ask('Nama'), 'email' => $this->ask('Email'), 'password' => $this->secret('Kata sandi (minimal 10 karakter, huruf dan angka)')];
        $v = Validator::make($data, ['name' => 'required|max:150', 'email' => 'required|email|unique:users', 'password' => ['required', Password::min(10)->letters()->numbers()]]);
        if ($v->fails()) {
            collect($v->errors()->all())->each(fn ($e) => $this->error($e));

            return self::FAILURE;
        }
        User::create($data + ['role' => Role::AsrAdmin]);
        $this->info('Admin ASR dibuat.');

        return self::SUCCESS;
    }
}
