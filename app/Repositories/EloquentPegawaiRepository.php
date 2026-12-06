<?php

namespace App\Repositories;

use App\Models\Pegawai;
use App\Models\User;
use App\Repositories\Contracts\PegawaiRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentPegawaiRepository implements PegawaiRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Pegawai>
     */
    public function queryVisibleTo(User $user, array $filters = []): Builder
    {
        return Pegawai::query()
            ->visibleTo($user)
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $q) use ($search): void {
                    $q->where('nama', 'like', "%{$search}%")
                        ->orWhere('nip', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($filters['status'] ?? null, ['pns', 'pppk'], true) ? $filters['status'] : null,
                fn (Builder $query, string $status) => $query->where('status_kepegawaian', $status),
            )
            ->when(
                isset($filters['unit_id']) && ctype_digit((string) $filters['unit_id']) ? (int) $filters['unit_id'] : null,
                fn (Builder $query, int $unitId) => $query->where('unit_id', $unitId),
            )
            ->orderBy('nama')
            ->orderBy('id');
    }

    public function listVisibleTo(User $user): Collection
    {
        return $this->queryVisibleTo($user)
            ->with(['unit', 'user'])
            ->get();
    }

    public function create(array $attributes): Pegawai
    {
        return Pegawai::create($attributes);
    }

    public function update(Pegawai $pegawai, array $attributes): Pegawai
    {
        $pegawai->update($attributes);

        return $pegawai;
    }

    public function delete(Pegawai $pegawai): void
    {
        $pegawai->delete();
    }
}
