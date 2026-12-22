<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Kdmp;
use App\Models\Kecamatan;
use App\Models\Shift;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class KdmpController extends Controller
{
    public function index(Request $request)
    {
        $territories = $request->user()->role === Role::AsrArea ? $request->user()->kecamatans()->select('kecamatans.id') : null;
        return Inertia::render('Admin/Kdmps', [
            'kdmps' => Kdmp::with('kecamatan', 'shifts:id')->withCount('users')->when($territories, fn ($q) => $q->whereIn('kecamatan_id', $territories))->orderBy('name')->get()->map(fn ($k) => [...$k->only('id', 'code', 'name', 'village', 'kecamatan_id', 'is_active', 'users_count'), 'kecamatan' => $k->kecamatan->name, 'reporting_since' => $k->reporting_since->format('Y-m-d'), 'shift_ids' => $k->shifts->pluck('id')]),
            'kecamatans' => Kecamatan::when($territories, fn ($q) => $q->whereIn('id', $territories))->orderBy('name')->get(['id', 'name']),
            'shifts' => Shift::where('is_active', true)->orderBy('start_time')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, ?Kdmp $kdmp = null)
    {
        $territories = $request->user()->role === Role::AsrArea ? $request->user()->kecamatans()->pluck('kecamatans.id')->map(fn ($id) => (int) $id)->all() : null;
        if ($territories !== null && $kdmp?->exists) {
            abort_unless(in_array((int) $kdmp->kecamatan_id, $territories, true), 403);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('kdmps')->ignore($kdmp?->id)],
            'name' => ['required', 'string', 'max:150'],
            'village' => ['required', 'string', 'max:100'],
            'kecamatan_id' => ['required', 'exists:kecamatans,id'],
            'reporting_since' => ['required', 'date_format:Y-m-d'],
            'is_active' => ['required', 'boolean'],
            'shift_ids' => ['array'],
            'shift_ids.*' => ['exists:shifts,id'],
        ], [], ['code' => 'kode', 'name' => 'nama KDMP', 'village' => 'desa/kelurahan', 'kecamatan_id' => 'kecamatan', 'reporting_since' => 'mulai wajib lapor']);
        if ($territories !== null && ! in_array((int) $data['kecamatan_id'], $territories, true)) {
            throw ValidationException::withMessages(['kecamatan_id' => 'Pilih kecamatan di wilayah ASR Anda.']);
        }
        DB::transaction(function () use ($kdmp, $data, $audit) {
            $model = $kdmp?->exists ? $kdmp : new Kdmp;
            $before = $model->exists ? $model->only('code', 'name', 'village', 'kecamatan_id', 'is_active') : null;
            $model->fill(collect($data)->except('shift_ids')->all())->save();
            $model->shifts()->sync($data['shift_ids'] ?? []);
            $audit->log($before ? 'kdmp.diubah' : 'kdmp.dibuat', $model, $before, $data);
        });

        return back()->with('success', 'KDMP tersimpan.');
    }

    /** CSV dengan judul kolom: kode,nama,desa,kecamatan,mulai_lapor (YYYY-MM-DD). Semua baris masuk atau tidak sama sekali. */
    public function import(Request $request, AuditLogger $audit)
    {
        $territories = $request->user()->role === Role::AsrArea ? $request->user()->kecamatans()->pluck('kecamatans.id')->map(fn ($id) => (int) $id)->all() : null;
        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:1024']]);
        $lines = array_values(array_filter(preg_split('/\R/', preg_replace('/^\xEF\xBB\xBF/', '', $request->file('file')->get())), fn ($l) => trim($l) !== ''));
        $sep = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $rows = array_map(fn ($l) => array_map('trim', str_getcsv($l, $sep, '"', '')), $lines);
        if (array_map('strtolower', array_shift($rows) ?? []) !== ['kode', 'nama', 'desa', 'kecamatan', 'mulai_lapor']) {
            throw ValidationException::withMessages(['file' => 'Judul kolom harus: kode,nama,desa,kecamatan,mulai_lapor.']);
        }
        $kecQuery = Kecamatan::query()->when($territories !== null, fn ($q) => $q->whereIn('id', $territories));
        $kec = $kecQuery->pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $codes = Kdmp::pluck('code')->mapWithKeys(fn ($c) => [mb_strtolower($c) => true]);
        $errors = $data = [];
        foreach ($rows as $i => $r) {
            $n = $i + 2;
            if (count($r) !== 5) {
                $errors[] = "Baris $n: jumlah kolom tidak sesuai.";

                continue;
            }
            [$code, $name, $village, $kecName, $since] = $r;
            $key = mb_strtolower($code);
            $problem = match (true) {
                $code === '' || $name === '' => 'kode dan nama wajib diisi',
                $village === '' => 'desa/kelurahan wajib diisi',
                isset($codes[$key]) => "kode $code sudah dipakai",
                ! isset($kec[mb_strtolower($kecName)]) => "kecamatan \"$kecName\" tidak dikenal",
                Validator::make(['d' => $since], ['d' => 'required|date_format:Y-m-d'])->fails() => 'tanggal mulai_lapor harus YYYY-MM-DD',
                default => null,
            };
            $codes[$key] = true;
            if ($problem) {
                $errors[] = "Baris $n: $problem.";
            } else {
                $data[] = ['code' => $code, 'name' => $name, 'village' => $village ?: null, 'kecamatan_id' => $kec[mb_strtolower($kecName)], 'reporting_since' => $since];
            }
        }
        if ($errors || ! $data) {
            throw ValidationException::withMessages(['file' => $errors ? implode(' ', array_slice($errors, 0, 8)).(count($errors) > 8 ? ' Dan '.(count($errors) - 8).' baris lain.' : '') : 'Berkas tidak berisi data.']);
        }
        DB::transaction(function () use ($data, $audit) {
            foreach ($data as $d) {
                Kdmp::create($d);
            }
            $audit->log('kdmp.diimpor', null, null, ['jumlah' => count($data), 'kode' => array_column($data, 'code')]);
        });

        return back()->with('success', count($data).' KDMP diimpor.');
    }
}
