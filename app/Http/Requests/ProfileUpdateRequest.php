<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => mb_strtolower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'current_password' => [
                'bail',
                Rule::requiredIf(fn () => mb_strtolower((string) $this->input('email')) !== mb_strtolower((string) $this->user()->email)),
                'nullable',
                'string',
                'current_password',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama maksimal :max karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.lowercase' => 'Email harus berhuruf kecil.',
            'email.max' => 'Email maksimal :max karakter.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'current_password.required' => 'Sandi saat ini wajib diisi untuk mengubah email.',
            'current_password.string' => 'Format sandi saat ini tidak valid.',
            'current_password.current_password' => 'Sandi saat ini salah.',
        ];
    }
}
