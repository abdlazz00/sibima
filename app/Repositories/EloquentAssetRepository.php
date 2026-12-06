<?php

namespace App\Repositories;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\User;
use App\Repositories\Contracts\AssetRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentAssetRepository implements AssetRepositoryInterface
{
    public function paginateVisibleTo(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryVisibleTo($user, $filters)
            ->with(['category.parent', 'unit', 'photos'])
            ->paginate($perPage)
            ->withQueryString();
    }

    public function queryVisibleTo(User $user, array $filters): Builder
    {
        $query = Asset::query()
            ->visibleTo($user)
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('nama_aset', 'like', "%{$search}%")
                        ->orWhere('kode_barang', 'like', "%{$search}%")
                        ->orWhere('no_dokumen', 'like', "%{$search}%");
                });
            })
            ->when($filters['category_id'] ?? null, function (Builder $query, $categoryId) {
                $query->whereIn('category_id', AssetCategory::query()
                    ->where('id', $categoryId)
                    ->orWhere('parent_id', $categoryId)
                    ->pluck('id'));
            })
            ->when($filters['unit_id'] ?? null, fn (Builder $query, $unitId) => $query->where('unit_id', $unitId))
            ->when($filters['kondisi'] ?? null, fn (Builder $query, $kondisi) => $query->where('kondisi', $kondisi));

        foreach (Asset::sortOrder($filters['urut'] ?? null) as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        return $query;
    }

    public function maxRegisterNumber(string $kodeBarang): int
    {
        return (int) Asset::query()
            ->where('kode_barang', $kodeBarang)
            ->lockForUpdate()
            ->max('nomor_register');
    }

    public function maxKodeBarangSuffix(string $prefix): int
    {
        $prefixDot = $prefix.'.';
        $prefixLen = strlen($prefixDot);

        return Asset::query()
            ->where('kode_barang', 'like', $prefixDot.'%')
            ->lockForUpdate()
            ->get(['kode_barang'])
            ->filter(function (Asset $asset) use ($prefixDot, $prefixLen): bool {
                if (! str_starts_with($asset->kode_barang, $prefixDot)) {
                    return false;
                }

                $rest = substr($asset->kode_barang, $prefixLen);

                return $rest !== '' && ctype_digit($rest);
            })
            ->map(fn (Asset $asset) => (int) substr($asset->kode_barang, $prefixLen))
            ->max() ?? 0;
    }

    public function findExistingKodeBarang(int $categoryId, string $namaAset): ?string
    {
        $cleanName = strtolower(trim($namaAset));

        return Asset::query()
            ->where('category_id', $categoryId)
            ->whereRaw('LOWER(TRIM(nama_aset)) = ?', [$cleanName])
            ->lockForUpdate()
            ->value('kode_barang');
    }

    public function create(array $attributes): Asset
    {
        return Asset::create($attributes);
    }

    public function update(Asset $asset, array $attributes): Asset
    {
        $asset->update($attributes);

        return $asset;
    }

    public function findMany(array $ids): Collection
    {
        return Asset::query()
            ->with('unit')
            ->whereIn('id', $ids)
            ->orderBy('kode_barang')
            ->orderBy('nomor_register')
            ->get();
    }
}
