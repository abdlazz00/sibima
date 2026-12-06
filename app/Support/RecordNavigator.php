<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class RecordNavigator
{
    /**
     * Ekstrak parameter query ter-whitelist yang bernilai scalar dan non-default.
     *
     * @param  list<string>  $allowedKeys
     * @return array<string, string>
     */
    public static function extractQuery(Request $request, array $allowedKeys, int $defaultPerPage = 15): array
    {
        $clean = [];
        $queryAll = $request->query->all();

        foreach ($allowedKeys as $key) {
            if ($key === 'page' || ! array_key_exists($key, $queryAll)) {
                continue;
            }

            $value = $queryAll[$key];

            if (! is_scalar($value)) {
                continue;
            }

            $stringValue = trim((string) $value);

            if ($stringValue === '' || $stringValue === 'all') {
                continue;
            }

            if ($key === 'per_page' && (int) $stringValue === $defaultPerPage) {
                continue;
            }

            $clean[$key] = $stringValue;
        }

        return $clean;
    }

    /**
     * Hitung tautan sebelumnya/selanjutnya, posisi, total, dan backUrl dari query ter-scope.
     *
     * @param  Builder<Model>  $filteredQuery
     * @param  Builder<Model>  $fallbackQuery
     * @param  array<string, scalar>  $activeQuery
     * @return array{
     *     prev: array{url: string, label: string}|null,
     *     next: array{url: string, label: string}|null,
     *     position: int,
     *     total: int,
     *     backUrl: string
     * }
     */
    public static function resolve(
        Builder $filteredQuery,
        Builder $fallbackQuery,
        int $currentId,
        string $showRoute,
        string $indexRoute,
        array $activeQuery,
        string $labelColumn,
        string $labelPrefix = '',
        int $perPage = 15,
        int $defaultPerPage = 15,
    ): array {
        $sanitizedQuery = self::sanitizeQuery($activeQuery, $defaultPerPage);
        $navQuery = $sanitizedQuery;
        $backQuery = $sanitizedQuery;
        $usedFallback = false;

        $ids = self::orderedIds($filteredQuery);
        $index = array_search($currentId, $ids, true);

        if ($index === false && $sanitizedQuery !== []) {
            $ids = self::orderedIds($fallbackQuery);
            $index = array_search($currentId, $ids, true);
            $navQuery = [];
            $usedFallback = true;
        }

        if ($index === false) {
            return [
                'prev' => null,
                'next' => null,
                'position' => 0,
                'total' => 0,
                'backUrl' => route($indexRoute, $backQuery),
            ];
        }

        $total = count($ids);
        $prevId = $ids[$index - 1] ?? null;
        $nextId = $ids[$index + 1] ?? null;
        $neighborIds = array_values(array_filter([$prevId, $nextId], static fn (?int $id): bool => $id !== null));

        $labels = [];
        if ($neighborIds !== []) {
            $model = $filteredQuery->getModel();
            $keyName = $model->getKeyName();
            $labels = $model->newQuery()
                ->whereIn($keyName, $neighborIds)
                ->pluck($labelColumn, $keyName)
                ->all();
        }

        $effectivePerPage = max(1, $perPage);
        if (! $usedFallback) {
            $targetPage = intdiv($index, $effectivePerPage) + 1;
            if ($targetPage > 1) {
                $backQuery['page'] = $targetPage;
            }
        }

        return [
            'prev' => $prevId !== null ? [
                'url' => route($showRoute, [$prevId, ...$navQuery]),
                'label' => $labelPrefix.(string) ($labels[$prevId] ?? ''),
            ] : null,
            'next' => $nextId !== null ? [
                'url' => route($showRoute, [$nextId, ...$navQuery]),
                'label' => $labelPrefix.(string) ($labels[$nextId] ?? ''),
            ] : null,
            'position' => $index + 1,
            'total' => $total,
            'backUrl' => route($indexRoute, $backQuery),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<int>
     */
    private static function orderedIds(Builder $query): array
    {
        $model = $query->getModel();
        $qualifiedKey = $model->getQualifiedKeyName();

        return array_map(
            'intval',
            (clone $query)->setEagerLoads([])->pluck($qualifiedKey)->all(),
        );
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, string>
     */
    private static function sanitizeQuery(array $query, int $defaultPerPage): array
    {
        $clean = [];

        foreach ($query as $key => $value) {
            if ($key === 'page' || ! is_scalar($value)) {
                continue;
            }

            $stringValue = trim((string) $value);

            if ($stringValue === '' || $stringValue === 'all') {
                continue;
            }

            if ($key === 'per_page' && (int) $stringValue === $defaultPerPage) {
                continue;
            }

            $clean[$key] = $stringValue;
        }

        return $clean;
    }
}
