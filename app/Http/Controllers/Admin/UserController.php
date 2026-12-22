<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Kdmp;
use App\Models\Kecamatan;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        $territories = $actor->role === Role::AsrArea ? $actor->kecamatans()->select('kecamatans.id') : null;
        $users = User::with(['kdmp', 'kecamatans:id,name'])
            ->when($territories, fn ($q) => $q->where('role', Role::Manager->value)->whereHas('kdmp', fn ($k) => $k->whereIn('kecamatan_id', $territories)))
            ->orderBy('name')->get();

        return Inertia::render('Admin/Users', [
            'users' => $users->map(fn ($u) => [...$u->only('id', 'name', 'email', 'phone', 'kdmp_id', 'is_active'), 'role' => $u->role->value, 'kdmp' => $u->kdmp?->name, 'kecamatan_ids' => $u->kecamatans->pluck('id')]),
            'roles' => $actor->role === Role::AsrArea ? [Role::Manager->value => Role::Manager->label()] : Role::options(),
            'kdmps' => Kdmp::when($territories, fn ($q) => $q->whereIn('kecamatan_id', $territories))->orderBy('name')->get(['id', 'name']),
            'kecamatans' => Kecamatan::when($territories, fn ($q) => $q->whereIn('id', $territories))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, ?User $user = null)
    {
        $actor = $request->user();
        $territories = $actor->role === Role::AsrArea ? $actor->kecamatans()->pluck('kecamatans.id')->map(fn ($id) => (int) $id)->all() : null;
        if ($territories !== null && $user?->exists) {
            abort_unless($user->role === Role::Manager && $user->kdmp && in_array($user->kdmp->kecamatan_id, $territories, true), 403);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\\+?[0-9\\s().-]{8,30}$/'],
            'role' => ['required', $territories !== null ? Rule::in([Role::Manager->value]) : Rule::enum(Role::class)],
            'kdmp_id' => ['nullable', 'required_if:role,'.Role::Manager->value, 'exists:kdmps,id'],
            'is_active' => ['required', 'boolean'],
            'kecamatan_ids' => ['nullable', 'array', 'required_if:role,'.Role::AsrAdmin->value, 'required_if:role,'.Role::AsrVerifier->value, 'required_if:role,'.Role::AsrArea->value],
            'kecamatan_ids.*' => ['integer', 'distinct', 'exists:kecamatans,id'],
        ], ['kdmp_id.required_if' => 'Manajer harus dihubungkan ke satu KDMP.'], ['name' => 'nama']);
        if ($data['role'] !== Role::Manager->value) {
            $data['kdmp_id'] = null;
        } elseif ($territories !== null && ! Kdmp::whereKey($data['kdmp_id'])->whereIn('kecamatan_id', $territories)->exists()) {
            throw ValidationException::withMessages(['kdmp_id' => 'KDMP harus berada di kecamatan wilayah ASR Anda.']);
        }
        $kecamatanIds = $data['kecamatan_ids'] ?? [];
        if ($data['role'] === Role::Manager->value) {
            $kecamatanIds = [];
        } elseif ($data['role'] !== Role::SuperAdmin->value && empty($kecamatanIds)) {
            throw ValidationException::withMessages(['kecamatan_ids' => 'Pilih minimal satu kecamatan untuk user ASR.']);
        }
        unset($data['kecamatan_ids']);
        if ($user?->is($actor) && ($data['role'] !== $actor->role->value || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'Anda tidak bisa mengubah role atau menonaktifkan akun sendiri.']);
        }

        $temporary = $user?->exists ? null : Str::password(12, symbols: false);
        DB::transaction(function () use ($user, $data, $temporary, $audit, $kecamatanIds) {
            $model = $user?->exists ? $user : new User;
            $before = $model->exists ? [...$model->only('name', 'email', 'phone', 'kdmp_id', 'is_active'), 'role' => $model->role->value] : null;
            $model->fill($data + ($temporary ? ['password' => $temporary, 'must_change_password' => true] : []))->save();
            $model->kecamatans()->sync($kecamatanIds);
            $audit->log($before ? 'pengguna.diubah' : 'pengguna.dibuat', $model, $before, $data);
        });

        return back()->with('success', 'Pengguna tersimpan.')->with('secret', $temporary ? ['email' => $data['email'], 'password' => $temporary] : null);
    }

    public function resetPassword(Request $request, User $user, AuditLogger $audit)
    {
        $actor = $request->user();
        if ($actor->role === Role::AsrArea) {
            abort_unless($user->role === Role::Manager && $user->kdmp && $actor->kecamatans()->whereKey($user->kdmp->kecamatan_id)->exists(), 403);
        }
        $temporary = Str::password(12, symbols: false);
        DB::transaction(function () use ($user, $temporary, $audit) {
            $user->forceFill(['password' => $temporary, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $audit->log('pengguna.reset_sandi', $user);
        });

        return back()->with('success', 'Kata sandi sementara dibuat.')->with('secret', ['email' => $user->email, 'password' => $temporary]);
    }
}
