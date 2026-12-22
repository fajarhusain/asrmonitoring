<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kecamatan;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class KecamatanController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/Kecamatans', [
            'kecamatans' => Kecamatan::withCount('kdmps')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('kecamatans', 'name')],
        ], [], ['name' => 'nama kecamatan']);

        DB::transaction(function () use ($data, $audit) {
            $kecamatan = Kecamatan::create($data);
            $audit->log('kecamatan.dibuat', $kecamatan, null, $data);
        });

        return back()->with('success', 'Kecamatan ditambahkan. Kecamatan ini bisa ditugaskan ke ASR dan dipakai saat membuat KDMP.');
    }
}
