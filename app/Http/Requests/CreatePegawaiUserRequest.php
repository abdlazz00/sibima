<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\Role;

class CreatePegawaiUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createUser', $this->route('pegawai'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $role = Role::with('permissions')->where('name', $this->input('role'))->first();
            if ($role && ! $this->user()->covers($role->permissions->pluck('name')->all(), $role->unit_scope)) {
                $validator->errors()->add('role', 'Anda tidak memiliki wewenang untuk memberikan role ini.');
            }
        }];
    }
}
