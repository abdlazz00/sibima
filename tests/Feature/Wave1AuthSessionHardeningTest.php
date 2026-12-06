<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

function seedSession(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome Windows',
        'payload' => base64_encode('test'),
        'last_activity' => now()->timestamp,
    ]);
}

it('invalidates other sessions and rotates remember_token on password update', function () {
    $user = userWithRole('kasubag');
    $oldToken = Str::random(60);
    $user->forceFill(['remember_token' => $oldToken])->saveQuietly();
    seedSession($user, 'other-device-session');

    $this->actingAs($user)
        ->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe($oldToken);
});

it('rejects password reset for inactive user and invalidates sessions for active user reset', function () {
    $inactive = userWithRole('kasubag');
    $inactive->update(['is_active' => false]);
    $inactiveToken = Password::createToken($inactive);

    $this->post(route('password.store'), [
        'token' => $inactiveToken,
        'email' => $inactive->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertSessionHasErrors('email');

    $active = userWithRole('kasubag');
    seedSession($active, 'active-reset-session');
    $activeToken = Password::createToken($active);

    $this->post(route('password.store'), [
        'token' => $activeToken,
        'email' => $active->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertRedirect(route('login'));

    expect(DB::table('sessions')->where('id', 'active-reset-session')->exists())->toBeFalse();
});

it('invalidates target user sessions and rotates remember_token when admin deactivates or resets password', function () {
    $superAdmin = userWithRole('super-admin');
    $target = userWithRole('admin_kecamatan', makeKecamatan());
    $oldToken = Str::random(60);
    $target->forceFill(['remember_token' => $oldToken])->saveQuietly();
    seedSession($target, 'target-session-1');

    $this->actingAs($superAdmin)
        ->patch(route('users.toggle-status', $target))
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'target-session-1')->exists())->toBeFalse()
        ->and($target->fresh()->remember_token)->not->toBe($oldToken);

    $target->update(['is_active' => true]);
    $tokenBeforeReset = $target->fresh()->remember_token;
    seedSession($target, 'target-session-2');

    $this->actingAs($superAdmin)
        ->put(route('users.update', $target), [
            'email' => $target->email,
            'is_active' => true,
            'role' => 'admin_kecamatan',
            'password' => 'new-admin-reset-pass',
            'password_confirmation' => 'new-admin-reset-pass',
        ])
        ->assertRedirect(route('users.show', $target));

    expect(DB::table('sessions')->where('id', 'target-session-2')->exists())->toBeFalse()
        ->and($target->fresh()->remember_token)->not->toBe($tokenBeforeReset);
});

it('validates password as string on confirm-password and ignores array email in LoginActivityRecorder', function () {
    $user = userWithRole('kasubag');

    $this->actingAs($user)
        ->post('/confirm-password', ['password' => ['not-a-string']])
        ->assertSessionHasErrors('password');

    $this->actingAs($user)
        ->post('/logout', ['email' => ['array-input']])
        ->assertRedirect('/');
});
