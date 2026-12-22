<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ShiftController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/Shifts', ['shifts' => Shift::orderBy('start_time')->get()->map(fn ($s) => [...$s->only('id', 'name', 'deadline_minutes', 'operating_days', 'is_active'), 'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5)])]);
    }

    public function store(Request $request, AuditLogger $audit, ?Shift $shift = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('shifts')->ignore($shift?->id)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'deadline_minutes' => ['required', 'integer', 'min:0', 'max:2880'],
            'operating_days' => ['required', 'array', 'min:1'],
            'operating_days.*' => ['integer', 'between:1,7', 'distinct'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'nama shift', 'start_time' => 'jam mulai', 'end_time' => 'jam tutup', 'deadline_minutes' => 'batas lapor', 'operating_days' => 'hari operasional']);
        DB::transaction(function () use ($shift, $data, $audit) {
            $model = $shift?->exists ? $shift : new Shift;
            $before = $model->exists ? $model->only(array_keys($data)) : null;
            $model->fill($data)->save();
            $audit->log($before ? 'shift.diubah' : 'shift.dibuat', $model, $before, $data);
        });

        return back()->with('success', 'Shift tersimpan.');
    }
}
