<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn () => ($u = $request->user()) ? [
                'name' => $u->name, 'role' => $u->role->value, 'roleLabel' => $u->role->label(), 'isAsr' => $u->isAsr(),
                'kdmp' => $u->kdmp?->name, 'unread' => $u->unreadNotifications()->count(),
            ] : null,
            'flash' => fn () => ['success' => $request->session()->get('success'), 'secret' => $request->session()->get('secret')],
        ];
    }
}
