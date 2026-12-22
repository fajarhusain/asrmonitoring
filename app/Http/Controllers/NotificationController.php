<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class NotificationController extends Controller
{
    public function latest(Request $request)
    {
        $user = $request->user();
        $items = $user->notifications()->latest()->limit(10)->get();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $items->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? 'Notifikasi baru',
                'body' => $n->data['body'] ?? '',
                'read' => (bool) $n->read_at,
            ])->values(),
        ]);
    }

    public function index(Request $request)
    {
        $sort = $request->validate(['sort' => ['nullable', Rule::in(['newest', 'oldest', 'unread'])]])['sort'] ?? 'newest';
        $query = $request->user()->notifications();
        match ($sort) {
            'oldest' => $query->oldest(),
            'unread' => $query->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')->latest(),
            default => $query->latest(),
        };

        return Inertia::render('Notifications', ['sort' => $sort, 'items' => $query->paginate(30)->withQueryString()
            ->through(fn ($n) => ['id' => $n->id, 'title' => $n->data['title'], 'body' => $n->data['body'], 'kind' => $n->data['kind'], 'read' => (bool) $n->read_at, 'at' => $n->created_at->format('Y-m-d H:i')])]);
    }

    public function open(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();

        return redirect($n->data['url'] ?? '/notifikasi');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
