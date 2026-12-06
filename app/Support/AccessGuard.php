<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/** Menjaga agar selalu ada pengguna aktif bercakupan global yang dapat mengelola role dan akses pengguna. */
final class AccessGuard
{
    public const REQUIRED = ['pengaturan.role', 'user.manage-access'];

    public const MESSAGE = 'Perubahan ini akan membuat tidak ada lagi pengguna aktif bercakupan penuh yang dapat mengelola role dan akses pengguna.';

    public static function isHolder(User $user): bool
    {
        if (! $user->is_active || $user->accessibleUnitIds() !== null) {
            return false;
        }

        return collect(self::REQUIRED)->every(fn (string $permission) => $user->can($permission));
    }

    /**
     * Pengguna aktif selain $exceptIds yang memegang semua izin pengelola dan cakupan penuh.
     *
     * @param  list<int>  $exceptIds
     * @return Collection<int, User>
     */
    public static function others(array $exceptIds): Collection
    {
        return User::where('is_active', true)
            ->whereNotIn('id', $exceptIds)
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->filter(fn (User $user) => self::isHolder($user));
    }

    /**
     * Apakah masih ada pemegang global bila izin dan/atau cakupan unit $role diganti.
     *
     * @param  list<string>  $permissions
     */
    public static function survivesRoleEdit(Role $role, array $permissions, ?string $newUnitScope = null): bool
    {
        $targetScope = $newUnitScope ?? $role->unit_scope;

        return User::where('is_active', true)
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->contains(function (User $user) use ($role, $permissions, $targetScope): bool {
                $firstRole = $user->roles->first();

                if ($firstRole === null) {
                    return false;
                }

                $effectiveScope = $user->unit_scope_override
                    ?: ($firstRole->id === $role->id ? $targetScope : ($firstRole->unit_scope ?? 'own'));

                if ($effectiveScope !== 'all') {
                    return false;
                }

                $granted = $user->permissions->pluck('name');

                foreach ($user->roles as $assigned) {
                    $granted = $granted->merge(
                        $assigned->id === $role->id ? $permissions : $assigned->permissions->pluck('name')
                    );
                }

                return array_diff(self::REQUIRED, $granted->all()) === [];
            });
    }
}
