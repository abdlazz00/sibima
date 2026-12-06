<?php

namespace App\Repositories;

use App\Models\AssetMutation;
use App\Models\User;
use App\Repositories\Contracts\AssetMutationRepositoryInterface;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AssetMutationRepository implements AssetMutationRepositoryInterface
{
    public function createWithItems(array $data, array $items): AssetMutation
    {
        return DB::transaction(function () use ($data, $items) {
            $mutation = AssetMutation::create($data);
            $mutation->items()->createMany($items);

            return $mutation;
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AssetMutation>
     */
    public function queryForUser(User $user, array $filters = []): Builder
    {
        $query = AssetMutation::query()
            ->when($filters['jenis'] ?? null, fn ($q, $jenis) => $q->where('jenis_mutasi', $jenis))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($w) => $w
                ->where('nomor_mutasi', 'like', "%{$search}%")
                ->orWhereHas('items.asset', fn ($a) => $a->where('nama_aset', 'like', "%{$search}%"))
                ->orWhereHas('originUnit', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('destinationUnit', fn ($u) => $u->where('name', 'like', "%{$search}%"))
            ));

        ListSort::apply($query, AssetMutation::SORTS, $filters['urut'] ?? null);

        $accessibleUnitIds = $user->accessibleUnitIds();
        if ($accessibleUnitIds !== null) {
            $query->where(function ($q) use ($accessibleUnitIds) {
                $q->whereIn('origin_unit_id', $accessibleUnitIds)
                    ->orWhereIn('destination_unit_id', $accessibleUnitIds);
            });
        }

        return $query;
    }

    public function paginateForUser(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryForUser($user, $filters)
            ->with(['originUnit', 'destinationUnit', 'creator', 'items.asset'])
            ->paginate($perPage)
            ->withQueryString();
    }
}
