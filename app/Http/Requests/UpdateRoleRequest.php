<?php

namespace App\Http\Requests;

use App\Support\AccessGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return ($actor?->can('pengaturan.role') ?? false) && $actor->canManageRole($this->route('role'));
    }

    public function rules(): array
    {
        $role = $this->route('role');
        $nameRule = $role->is_system
            ? 'nullable|string'
            : 'required|string|max:50|regex:/^[a-z0-9_]+$/|unique:roles,name,'.$role->id;

        return [
            'name' => $nameRule,
            'display_name' => 'required|string|max:100',
            'unit_scope' => 'required|in:all,binaan,own',
            'unit_head_of' => 'nullable|in:kecamatan,kelurahan',
            'description' => 'nullable|string|max:255',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ];
    }

    /** Perubahan izin role tidak boleh menelantarkan akses pengelola. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $role = $this->route('role');

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $incomingPermissions = $this->has('permissions')
                ? ($this->input('permissions') ?? [])
                : $role->permissions->pluck('name')->all();
            $incomingScope = (string) $this->input('unit_scope', $role->unit_scope);

            if (! $this->user()->covers($incomingPermissions, $incomingScope)) {
                $validator->errors()->add('permissions', 'Izin atau cakupan unit melebihi milik Anda.');
            }

            if (AccessGuard::others([])->isNotEmpty()
                && ! AccessGuard::survivesRoleEdit($role, $incomingPermissions, $incomingScope)) {
                $errorKey = ! AccessGuard::survivesRoleEdit($role, $incomingPermissions, $role->unit_scope)
                    ? 'permissions'
                    : 'unit_scope';
                $validator->errors()->add($errorKey, AccessGuard::MESSAGE);
            }
        }];
    }
}
