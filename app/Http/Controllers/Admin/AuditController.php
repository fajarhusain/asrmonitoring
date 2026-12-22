<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['action' => ['nullable', 'string', 'max:60'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        return Inertia::render('Admin/Audit', [
            'filters' => $f,
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'logs' => AuditLog::with('user')->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
                ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
                ->orderByDesc('id')->paginate(50)->withQueryString()
                ->through(fn ($a) => ['id' => $a->id, 'at' => $a->created_at->format('Y-m-d H:i'), 'user' => $a->user?->name ?? 'Sistem', 'action' => $a->action, 'subject' => $a->auditable_type ? $a->auditable_type.' #'.$a->auditable_id : null,
                    'report_id' => $a->daily_close_shift_id, 'ip' => $a->ip_address, 'before' => $a->before, 'after' => $a->after]),
        ]);
    }
}
