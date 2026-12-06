<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\ApprovalRequestStep;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use Database\Seeders\PermissionSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('pengaturan.role'), 403);

        $actor = $request->user();
        $roles = Role::withCount('users')
            ->with('permissions')
            ->get()
            ->map(fn ($r) => $this->rolePayload($r, $actor));

        return Inertia::render('Roles/Index', [
            'roles' => $roles,
            'permissionGroups' => PermissionSeeder::PERMISSION_GROUPS,
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('pengaturan.role'), 403);

        return Inertia::render('Roles/Create', [
            'permissionGroups' => PermissionSeeder::PERMISSION_GROUPS,
        ]);
    }

    public function edit(Request $request, Role $role): Response
    {
        abort_unless($request->user()->can('pengaturan.role') && $request->user()->canManageRole($role), 403);

        return Inertia::render('Roles/Edit', [
            'role' => $this->rolePayload($role->loadCount('users')->load('permissions'), $request->user()),
            'permissionGroups' => PermissionSeeder::PERMISSION_GROUPS,
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $role = Role::create([
            'name' => $request->validated('name'),
            'display_name' => $request->validated('display_name'),
            'unit_scope' => $request->validated('unit_scope'),
            'unit_head_of' => $request->validated('unit_head_of'),
            'description' => $request->validated('description'),
            'is_system' => false,
        ]);

        if ($request->has('permissions')) {
            $role->syncPermissions($request->validated('permissions') ?? []);
            $afterPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

            if ($afterPermissions !== []) {
                activity('role')
                    ->performedOn($role)
                    ->causedBy($request->user())
                    ->event('updated')
                    ->withChanges([
                        'old' => ['permissions' => []],
                        'attributes' => ['permissions' => $afterPermissions],
                    ])
                    ->log('updated');
            }
        }

        return redirect()->route('roles.index')->with('success', "Role {$role->display_name} berhasil dibuat.");
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        DB::transaction(function () use ($request, $role): void {
            $oldName = $role->name;
            $data = [
                'display_name' => $request->validated('display_name'),
                'unit_scope' => $request->validated('unit_scope'),
                'unit_head_of' => $request->validated('unit_head_of'),
                'description' => $request->validated('description'),
            ];

            if (! $role->is_system && $request->filled('name')) {
                $data['name'] = $request->validated('name');
            }

            $role->update($data);

            if (isset($data['name']) && $data['name'] !== $oldName) {
                WorkflowStep::where('approver_role', $oldName)->update(['approver_role' => $data['name']]);
                ApprovalRequestStep::where('approver_role', $oldName)->update(['approver_role' => $data['name']]);
            }

            if ($request->has('permissions')) {
                $beforePermissions = $role->permissions()->pluck('name')->sort()->values()->all();
                $role->syncPermissions($request->validated('permissions') ?? []);
                $afterPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

                if ($beforePermissions !== $afterPermissions) {
                    activity('role')
                        ->performedOn($role)
                        ->causedBy($request->user())
                        ->event('updated')
                        ->withChanges([
                            'old' => ['permissions' => $beforePermissions],
                            'attributes' => ['permissions' => $afterPermissions],
                        ])
                        ->log('updated');
                }
            }
        });

        return redirect()->route('roles.index')->with('success', "Role {$role->display_name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->can('pengaturan.role') && $request->user()->canManageRole($role), 403);

        if ($role->is_system) {
            return back()->with('error', 'Role sistem tidak boleh dihapus.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Role ini masih digunakan oleh pengguna aktif dan tidak dapat dihapus.');
        }

        $usedInWorkflow = WorkflowStep::where('approver_role', $role->name)->exists()
            || ApprovalRequestStep::where('approver_role', $role->name)
                ->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))
                ->exists();

        if ($usedInWorkflow) {
            return back()->with('error', 'Role ini masih digunakan pada alur persetujuan dan tidak dapat dihapus.');
        }

        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rolePayload(Role $role, ?User $actor = null): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'display_name' => $role->display_name ?? $role->name,
            'unit_scope' => $role->unit_scope,
            'unit_head_of' => $role->unit_head_of,
            'is_system' => (bool) $role->is_system,
            'description' => $role->description,
            'users_count' => $role->users_count,
            'permissions_count' => $role->permissions->count(),
            'permissions' => $role->permissions->pluck('name')->all(),
            'can_manage' => $actor !== null ? $actor->canManageRole($role) : false,
        ];
    }
}
