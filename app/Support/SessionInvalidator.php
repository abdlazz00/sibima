<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Memutus sesi di tabel `sessions` sekaligus memutar `remember_token` agar cookie ingat-saya ikut hangus. */
final class SessionInvalidator
{
    public static function invalidateOthers(User $user, ?string $currentSessionId): void
    {
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
            ->delete();

        self::rotateRememberToken($user);
    }

    public static function invalidateAll(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();

        self::rotateRememberToken($user);
    }

    public static function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
