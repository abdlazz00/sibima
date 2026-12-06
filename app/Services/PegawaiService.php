<?php

namespace App\Services;

use App\Models\Pegawai;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\Contracts\PegawaiRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PegawaiService
{
    public const FIELDS = ['nama', 'nip', 'pangkat_golongan', 'jabatan', 'status_kepegawaian', 'no_hp', 'email_dinas'];

    public function __construct(private readonly PegawaiRepositoryInterface $pegawais) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, ?UploadedFile $foto, User $actor): Pegawai
    {
        $unitId = $actor->unit_id;

        if (! empty($data['unit_id'])) {
            $requested = Unit::find((int) $data['unit_id']);

            if ($requested !== null && $actor->canAccessUnit($requested)) {
                $unitId = $requested->id;
            }
        }

        $pegawai = $this->pegawais->create([
            ...Arr::only($data, self::FIELDS),
            'unit_id' => $unitId,
        ]);

        return $this->attachPhoto($pegawai, $foto);
    }

    /** @param array<string, mixed> $data */
    public function update(Pegawai $pegawai, array $data, ?UploadedFile $foto): Pegawai
    {
        $attributes = Arr::only($data, self::FIELDS);
        $targetUnitId = isset($data['unit_id']) ? (int) $data['unit_id'] : (int) $pegawai->unit_id;
        $unitChanged = $targetUnitId !== (int) $pegawai->unit_id;

        DB::transaction(function () use ($pegawai, $attributes, $targetUnitId, $unitChanged): void {
            if ($unitChanged) {
                if ($pegawai->assets()->exists()) {
                    throw ValidationException::withMessages([
                        'unit_id' => 'Pegawai masih memegang aset. Lakukan pengembalian atau mutasi aset terlebih dahulu sebelum memindahkan unit.',
                    ]);
                }

                $attributes['unit_id'] = $targetUnitId;
            }

            $this->pegawais->update($pegawai, $attributes);

            if ($unitChanged && $pegawai->user_id !== null) {
                $pegawai->user()->update(['unit_id' => $targetUnitId]);
            }
        });

        return $this->attachPhoto($pegawai->refresh(), $foto);
    }

    public function delete(Pegawai $pegawai): void
    {
        $foto = $pegawai->foto_profile;

        $this->pegawais->delete($pegawai);

        if ($foto) {
            app(ThumbnailService::class)->deleteThumbnails($foto);
            Storage::disk('public')->delete($foto);
        }
    }

    public function createLoginForPegawai(Pegawai $pegawai, string $email, string $password, string $role): User
    {
        if ($pegawai->user_id !== null) {
            throw ValidationException::withMessages(['email' => 'Pegawai ini sudah punya akun login.']);
        }

        return DB::transaction(function () use ($pegawai, $email, $password, $role) {
            $user = User::create([
                'name' => $pegawai->nama,
                'email' => $email,
                'password' => Hash::make($password),
                'unit_id' => $pegawai->unit_id,
            ]);
            $user->markEmailAsVerified();

            $user->assignRole($role);
            $pegawai->update(['user_id' => $user->id]);

            return $user;
        });
    }

    /** @param list<string> $directPermissions */
    public function updateUserAccess(User $user, string $role, array $directPermissions = [], ?string $scopeOverride = null): void
    {
        DB::transaction(function () use ($user, $role, $directPermissions, $scopeOverride): void {
            $beforeRoles = $user->roles()->pluck('name')->sort()->values()->all();
            $beforeDirect = $user->permissions()->pluck('name')->sort()->values()->all();

            $user->syncRoles([$role]);
            $user->syncPermissions($directPermissions);
            $user->update(['unit_scope_override' => $scopeOverride]);

            $afterRoles = $user->roles()->pluck('name')->sort()->values()->all();
            $afterDirect = $user->permissions()->pluck('name')->sort()->values()->all();

            $old = [];
            $new = [];

            if ($beforeRoles !== $afterRoles) {
                $old['roles'] = $beforeRoles;
                $new['roles'] = $afterRoles;
            }

            if ($beforeDirect !== $afterDirect) {
                $old['direct_permissions'] = $beforeDirect;
                $new['direct_permissions'] = $afterDirect;
            }

            if ($new !== []) {
                activity('user')
                    ->performedOn($user)
                    ->causedBy(auth()->user())
                    ->event('updated')
                    ->withChanges([
                        'old' => $old,
                        'attributes' => $new,
                    ])
                    ->log('updated');
            }
        });
    }

    private function attachPhoto(Pegawai $pegawai, ?UploadedFile $foto): Pegawai
    {
        if ($foto === null) {
            return $pegawai;
        }

        if ($pegawai->foto_profile) {
            app(ThumbnailService::class)->deleteThumbnails($pegawai->foto_profile);
            Storage::disk('public')->delete($pegawai->foto_profile);
        }

        $path = $foto->store("pegawais/{$pegawai->id}", 'public');
        app(ThumbnailService::class)->generate($path);
        $pegawai->update(['foto_profile' => $path]);

        return $pegawai;
    }
}
