<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'password', 'role', 'kdmp_id', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['is_active' => true, 'must_change_password' => false];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function kdmp()
    {
        return $this->belongsTo(Kdmp::class);
    }

    public function kecamatans()
    {
        return $this->belongsToMany(Kecamatan::class);
    }

    public function canAccessKecamatan(?int $kecamatanId): bool
    {
        if ($this->role === Role::SuperAdmin) return true;

        return $this->isAsr() && $kecamatanId !== null && $this->kecamatans()->whereKey($kecamatanId)->exists();
    }

    public function isAsr(): bool
    {
        return $this->role->isAsr();
    }
}
