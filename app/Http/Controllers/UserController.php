<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Http\Requests\UpdateUserRequest;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStep;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Pegawai;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkflowChangeLog;
use App\Models\WorkflowStep;
use App\Services\PegawaiService;
use App\Services\ThumbnailService;
use App\Support\AccessGuard;
use App\Support\PerPage;
use App\Support\SessionInvalidator;
use Database\Seeders\PermissionSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('user.view'), 403);

        $actor = $request->user();
        $accessibleUnitIds = $actor->accessibleUnitIds();

        $query = User::with(['pegawai.unit', 'roles.permissions', 'permissions', 'unit'])
            ->when($accessibleUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $accessibleUnitIds));

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', fn ($pq) => $pq->where('nip', 'like', "%{$search}%")->orWhere('nama', 'like', "%{$search}%"));
            });
        }

        if ($role = $request->input('role')) {
            $query->whereHas('roles', fn ($rq) => $rq->where('name', $role));
        }

        if ($unitId = $request->input('unit_id')) {
            $query->where('unit_id', $unitId);
        }

        if ($status = $request->input('status')) {
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $perPage = PerPage::resolve($request);
        $users = $query->latest('id')->paginate($perPage)->withQueryString()->through(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'is_active' => (bool) $u->is_active,
            'can_manage' => $actor->canManage($u),
            'foto_profile_url' => $u->foto_profile_url,
            'foto_profile_thumbnail_url' => $u->foto_profile_thumbnail_url,
            'pegawai' => $u->pegawai ? [
                'id' => $u->pegawai->id,
                'nama' => $u->pegawai->nama,
                'nip' => $u->pegawai->nip,
                'jabatan' => $u->pegawai->jabatan,
            ] : null,
            'unit' => $u->unit ? [
                'id' => $u->unit->id,
                'name' => $u->unit->name,
            ] : null,
            'roles' => $u->roles->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'display_name' => $r->display_name ?? $r->name,
            ]),
            'direct_permissions_count' => $u->permissions->count(),
            'direct_permissions' => $u->permissions->pluck('name')->all(),
            'unit_scope_override' => $u->unit_scope_override,
            'created_at' => $u->created_at?->format('d/m/Y H:i'),
        ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(['id', 'name', 'display_name']),
            'units' => Unit::orderBy('name')
                ->when($accessibleUnitIds !== null, fn ($q) => $q->whereIn('id', $accessibleUnitIds))
                ->get(['id', 'name', 'type']),
            'filters' => [...$request->only(['search', 'role', 'unit_id', 'status']), 'per_page' => $perPage],
            'can' => [
                'manageAccess' => $actor->can('user.manage-access'),
                'toggleStatus' => $actor->can('user.toggle-status'),
                'delete' => $actor->can('user.delete'),
            ],
        ]);
    }

    public function show(User $user, Request $request): Response
    {
        abort_unless($request->user()->can('user.view'), 403);

        $actor = $request->user();
        $accessibleUnitIds = $actor->accessibleUnitIds();
        if ($accessibleUnitIds !== null && ! in_array($user->unit_id, $accessibleUnitIds, true)) {
            abort(403);
        }

        $user->load(['pegawai.unit', 'roles.permissions', 'permissions', 'unit']);

        // Kelompokkan izin efektif per modul
        $directPermissions = $user->permissions->pluck('name')->all();
        $effectivePermissions = $user->getAllPermissions()->pluck('name')->all();

        $groupedPermissions = [];
        foreach (PermissionSeeder::PERMISSION_GROUPS as $groupName => $groupPerms) {
            $activeInGroup = array_intersect($groupPerms, $effectivePermissions);
            if (! empty($activeInGroup)) {
                $groupedPermissions[$groupName] = array_values($activeInGroup);
            }
        }

        $canManage = $actor->canManage($user);
        $isSelf = $user->id === $actor->id;

        return Inertia::render('Users/Show', [
            'user' => [
                ...$user->only(['id', 'name', 'email', 'unit_id']),
                'is_active' => (bool) $user->is_active,
                'foto_profile_url' => $user->foto_profile_url,
                'unit' => $user->unit?->only(['id', 'name']),
                'pegawai' => $user->pegawai ? [
                    ...$user->pegawai->only(['id', 'nama', 'nip', 'jabatan', 'no_hp']),
                    'unit_nama' => $user->pegawai->unit?->name,
                ] : null,
                'roles' => $user->roles->map(fn ($r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'display_name' => $r->display_name ?? $r->name,
                    'unit_scope' => $r->unit_scope,
                    'description' => $r->description,
                ]),
                'direct_permissions' => $directPermissions,
                'unit_scope_override' => $user->unit_scope_override,
                'created_at' => $user->created_at?->format('d/m/Y H:i'),
            ],
            'effectivePermissions' => $groupedPermissions,
            'can' => [
                'manageAccess' => $canManage && $actor->can('user.manage-access'),
                'toggleStatus' => $canManage && ! $isSelf && $actor->can('user.toggle-status'),
                'delete' => $canManage && ! $isSelf && $actor->can('user.delete'),
            ],
        ]);
    }

    public function edit(User $user, Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('user.manage-access') && $actor->canManage($user), 403);

        $user->load(['pegawai.unit', 'roles.permissions', 'permissions', 'unit']);
        $currentRoleName = $user->roles->first()?->name ?? '';

        $roles = Role::with('permissions')
            ->get()
            ->filter(fn (Role $r) => $r->name === $currentRoleName || $actor->covers($r->permissions->pluck('name')->all(), $r->unit_scope))
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'display_name' => $r->display_name ?? $r->name,
                'unit_scope' => $r->unit_scope,
                'permissions' => $r->permissions->pluck('name')->all(),
            ])
            ->values();

        $permissionGroups = [];
        foreach (PermissionSeeder::PERMISSION_GROUPS as $groupName => $groupPerms) {
            $allowed = array_values(array_filter(
                $groupPerms,
                fn (string $perm): bool => $actor->covers([$perm]),
            ));
            if ($allowed !== []) {
                $permissionGroups[$groupName] = $allowed;
            }
        }

        $isSelf = $user->id === $actor->id;
        $roleLocked = $isSelf && AccessGuard::isHolder($user) && AccessGuard::others([$user->id])->isEmpty();
        $allowedScopes = array_values(array_filter(
            ['own', 'binaan', 'all'],
            fn (string $scope): bool => $actor->covers([], $scope),
        ));

        return Inertia::render('Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'foto_profile_url' => $user->foto_profile_url,
                'role' => $currentRoleName,
                'direct_permissions' => $user->permissions->pluck('name')->all(),
                'unit_scope_override' => $user->unit_scope_override,
                'pegawai' => $user->pegawai ? [
                    'id' => $user->pegawai->id,
                    'nama' => $user->pegawai->nama,
                    'nip' => $user->pegawai->nip,
                    'jabatan' => $user->pegawai->jabatan,
                ] : null,
                'unit' => $user->unit ? [
                    'id' => $user->unit->id,
                    'name' => $user->unit->name,
                ] : null,
            ],
            'roles' => $roles,
            'permissionGroups' => $permissionGroups,
            'canResetPassword' => $actor->can('user.reset-password'),
            'canToggleStatus' => ! $isSelf && $actor->can('user.toggle-status'),
            'canDelete' => ! $isSelf && $actor->can('user.delete'),
            'canEditEmail' => $isSelf || $actor->can('user.reset-password'),
            'roleLocked' => $roleLocked,
            'allowedScopes' => $allowedScopes,
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, PegawaiService $pegawaiService): RedirectResponse
    {
        // Proteksi self: tidak boleh menonaktifkan akun sendiri
        if ($user->id === $request->user()->id && ! $request->boolean('is_active')) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $role = Role::where('name', $request->validated('role'))->with('permissions')->firstOrFail();
        $directPermissions = $request->validated('direct_permissions') ?? [];
        $scopeOverride = $request->validated('unit_scope_override');
        $effectiveScope = $scopeOverride ?: $role->unit_scope;
        $remainsAdmin = $request->boolean('is_active')
            && $effectiveScope === 'all'
            && array_diff(AccessGuard::REQUIRED, array_merge($role->permissions->pluck('name')->all(), $directPermissions)) === [];

        $blocked = DB::transaction(function () use ($request, $user, $pegawaiService, $remainsAdmin, $directPermissions, $scopeOverride): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $remainsAdmin && AccessGuard::isHolder($locked) && AccessGuard::others([$locked->id])->isEmpty()) {
                return true;
            }

            $updateData = [
                'email' => $request->validated('email'),
                'is_active' => $request->boolean('is_active'),
            ];

            if ($request->filled('password')) {
                $updateData['password'] = $request->validated('password');
            }

            $locked->update($updateData);

            $pegawaiService->updateUserAccess(
                $locked,
                $request->validated('role'),
                $directPermissions,
                $scopeOverride,
            );

            return false;
        });

        if ($blocked) {
            return back()->with('error', AccessGuard::MESSAGE);
        }

        if ($request->filled('password') || ! $request->boolean('is_active')) {
            SessionInvalidator::invalidateAll($user->fresh() ?? $user);
        }

        return redirect()->route('users.show', $user)->with('success', "Akun {$user->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('user.toggle-status') && $request->user()->canManage($user), 403);

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $result = DB::transaction(function () use ($user): ?bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_active && AccessGuard::isHolder($locked) && AccessGuard::others([$locked->id])->isEmpty()) {
                return null;
            }

            $locked->update(['is_active' => ! $locked->is_active]);

            return $locked->is_active;
        });

        if ($result === null) {
            return back()->with('error', AccessGuard::MESSAGE);
        }

        if (! $result) {
            SessionInvalidator::invalidateAll($user->fresh() ?? $user);
        }

        $statusText = $result ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Status akun {$user->name} berhasil {$statusText}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('user.delete') && $request->user()->canManage($user), 403);

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($this->hasAuditOrWorkflowReferences($user)) {
            return back()->with('error', 'Akun ini memiliki riwayat dokumen transaksi atau masih terdaftar sebagai approver alur persetujuan sehingga tidak dapat dihapus demi integritas data. Silakan nonaktifkan akun ini sebagai gantinya.');
        }

        $blocked = DB::transaction(function () use ($user): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (AccessGuard::isHolder($locked) && AccessGuard::others([$locked->id])->isEmpty()) {
                return true;
            }

            Pegawai::where('user_id', $locked->id)->update(['user_id' => null]);
            $locked->syncRoles([]);
            $locked->syncPermissions([]);
            $locked->delete();

            return false;
        });

        if ($blocked) {
            return back()->with('error', AccessGuard::MESSAGE);
        }

        if (filled($user->foto_profile)) {
            app(ThumbnailService::class)->deleteThumbnails($user->foto_profile);
            Storage::disk('public')->delete($user->foto_profile);
        }

        return redirect()->route('users.index')->with('success', 'Akun pengguna berhasil dihapus.');
    }

    private function hasAuditOrWorkflowReferences(User $user): bool
    {
        return $user->approvalActions()->exists()
            || ApprovalRequest::where('created_by', $user->id)->exists()
            || BeritaAcaraPenerimaan::where('created_by', $user->id)->exists()
            || AssetMutation::where('created_by', $user->id)->exists()
            || AssetReport::where('created_by', $user->id)->exists()
            || AssetRequest::where('created_by', $user->id)->exists()
            || WorkflowChangeLog::where('user_id', $user->id)->exists()
            || WorkflowStep::where('approver_user_id', $user->id)->exists()
            || ApprovalRequestStep::where('approver_user_id', $user->id)
                ->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))
                ->exists();
    }
}
