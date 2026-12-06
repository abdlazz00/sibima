<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SessionInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ], [
            'current_password.required' => 'Sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Sandi saat ini salah.',
            'password.required' => 'Sandi baru wajib diisi.',
            'password.min' => 'Sandi minimal :min karakter.',
            'password.confirmed' => 'Konfirmasi sandi tidak cocok.',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        SessionInvalidator::invalidateOthers($request->user(), $request->session()->getId());

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
