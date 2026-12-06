<?php

namespace App\Http\Middleware;

use App\Services\ApprovalWorkflowService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn (): array => [
                'user' => $this->authUser($request),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'pending_approvals' => fn () => ($request->user()
                && $request->user()->can('persetujuan.view')
                && $request->user()->can('persetujuan.act'))
                ? app(ApprovalWorkflowService::class)->pendingFor($request->user())->count()
                : 0,
            'notifications' => fn (): array => $request->user() ? [
                'unread_count' => $request->user()->unreadNotifications()->count(),
                'items' => $request->user()->unreadNotifications()->latest()->take(5)->get()->map(fn ($n) => [
                    'id' => $n->id,
                    'message' => $n->data['message'] ?? '',
                    'created_at' => $n->created_at->diffForHumans(),
                ]),
            ] : ['unread_count' => 0, 'items' => []],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function authUser(Request $request): ?array
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        $user->loadMissing(['roles', 'unit']);
        $firstRole = $user->roles->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'foto_profile_url' => $user->foto_profile_url,
            'foto_profile_thumbnail_url' => $user->foto_profile_thumbnail_url,
            'role_label' => $firstRole?->display_name ?? $firstRole?->name,
            'roles' => $user->getRoleNames()->toArray(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'unit' => $user->unit ? [
                'id' => $user->unit->id,
                'name' => $user->unit->name,
                'type' => $user->unit->type,
            ] : null,
        ];
    }
}
