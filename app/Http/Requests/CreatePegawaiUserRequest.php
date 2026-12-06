<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePegawaiUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createUser', $this->route('pegawai'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => mb_strtolower(trim($this->input('email'))),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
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
