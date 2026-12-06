<?php

namespace App\Repositories\Contracts;

use App\Models\AssetMutation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

interface AssetMutationRepositoryInterface
{
    public function createWithItems(array $data, array $items): AssetMutation;

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AssetMutation>
     */
    public function queryForUser(User $user, array $filters = []): Builder;

    public function paginateForUser(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
