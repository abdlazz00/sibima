# Navigasi Sebelumnya / Selanjutnya pada Halaman Detail (`Show`) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menambahkan komponen UI navigasi `Sebelumnya / Selanjutnya` beserta indikator posisi (`3 / 42`), tooltip label tujuan, dan breadcrumb `backUrl` filter-aware pada 6 halaman detail (`Assets/Show`, `Penerimaan/Show`, `AssetMutations/Show`, `AssetRequests/Show`, `AssetReports/Show`, `Pegawai/Show`).

**Architecture:** Satu helper backend stateless `App\Support\RecordNavigator` menerima query builder ter-scope + ter-filter yang sama persis dengan `index()` di masing-masing modul dan menghasilkan prop Inertia `navigation` (`{ prev, next, position, total, backUrl }`) berbasis parameter URL query string. Di frontend, komponen reusable `RecordNavigation` terpasang di baris atas `PageHeader` sejajar breadcrumb, didukung helper `showHref()` pada 6 halaman `Index` dan pembungkusan ber-`key={id}` pada 6 halaman `Show` agar state lokal ter-reset saat berpindah record.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia.js v2 (`@inertiajs/react`), React 19, TypeScript 5, Tailwind CSS, Untitled UI React Aria components (`Button`, `Tooltip`), Pest 5, Laravel Pint.

**Spec:** `docs/superpowers/specs/2026-12-06-navigasi-detail-sebelumnya-selanjutnya-design.md`

## Global Constraints

- **Bahasa UI:** Bahasa Indonesia (`Sebelumnya`, `Selanjutnya`, `Navigasi antar data`).
- **Dependensi:** Tidak ada penambahan paket PHP maupun JS baru.
- **Konvensi PHP:** Wajib kurung kurawal untuk semua struktur kontrol, return type & parameter type eksplisit, jalankan `vendor/bin/pint --dirty --format agent` setelah mengubah file PHP.
- **Konvensi Shell (Windows PowerShell 5.1):** Jangan gunakan `&&` atau `||`; pakai `;` dan cek `$LASTEXITCODE`.
- **RBAC:** `Gate::authorize('view', $model)` selalu berjalan sebelum `RecordNavigator::resolve()`, dan `RecordNavigator` hanya membaca query builder yang sudah di-scope untuk user aktif.
- **Cakupan ketat:** Hanya 6 halaman `Show` (`Assets`, `Penerimaan`, `AssetMutations`, `AssetRequests`, `AssetReports`, `Pegawai`). Di luar cakupan: `Users/Show`, halaman `Edit`/`Create`, shortcut keyboard, Inertia hover `prefetch`, bar navigasi bawah.
- **URL bersih:** Parameter default (`page`, `per_page` sama dengan default modul, nilai kosong/`'all'`) tidak boleh ditempel ke URL `Show` maupun `backUrl`.
- **Reset state React 19:** Gunakan sub-komponen ber-`key={record.id}` (bukan `setState` di dalam `useEffect`) agar lolos ESLint `react-hooks` dengan 0 error.

---

### File Map

**Create:**
- `app/Support/RecordNavigator.php` — helper stateless untuk ekstraksi query whitelist dan kalkulasi `prev`, `next`, `position`, `total`, `backUrl`.
- `resources/js/lib/navigation.ts` — helper `showHref()` pembuat URL detail yang hanya menempelkan parameter aktif.
- `resources/js/Components/RecordNavigation.tsx` — komponen UI `[ ‹ Sebelumnya ]  3 / 42  [ Selanjutnya › ]` + tooltip tujuan.
- `tests/Feature/RecordNavigatorTest.php` — pengujian komprehensif kontrak `RecordNavigator`.
- `tests/Feature/RecordNavigationTest.php` — pengujian fitur 6 modul `Show` (filter/sort, RBAC, fallback approve).

**Modify:**
- `app/Http/Controllers/AssetController.php` — kirim prop `navigation` di `show()`.
- `app/Repositories/Contracts/AssetMutationRepositoryInterface.php` & `app/Repositories/AssetMutationRepository.php` — ekstrak `queryForUser()` dan pakai di `paginateForUser()` serta `AssetMutationController::show()`.
- `app/Http/Controllers/AssetMutationController.php` — kirim prop `navigation` di `show()`.
- `app/Http/Controllers/PenerimaanAsetController.php` — ekstrak `visibleQuery()` dan kirim prop `navigation` di `show()`.
- `app/Http/Controllers/AssetRequestController.php` — ekstrak `visibleQuery()` dan kirim prop `navigation` di `show()`.
- `app/Http/Controllers/AssetReportController.php` — ekstrak `visibleQuery()` dan kirim prop `navigation` di `show()`.
- `app/Repositories/Contracts/PegawaiRepositoryInterface.php` & `app/Repositories/EloquentPegawaiRepository.php` — tambah `queryVisibleTo()` dengan filter `search`, `status`, `unit_id` dan sort `nama ASC, id ASC`.
- `app/Http/Controllers/PegawaiController.php` — kirim prop `navigation` di `show()`.
- `resources/js/types/index.d.ts` — tambah `RecordNavigationItem` & `RecordNavigation`.
- `resources/js/Components/PageHeader.tsx` — tambah prop opsional `navigation?: RecordNavigation | null`.
- `resources/js/Pages/Assets/Show.tsx`, `resources/js/Pages/Penerimaan/Show.tsx`, `resources/js/Pages/AssetMutations/Show.tsx`, `resources/js/Pages/AssetRequests/Show.tsx`, `resources/js/Pages/AssetReports/Show.tsx`, `resources/js/Pages/Pegawai/Show.tsx` — pasang `navigation`, `navigation.backUrl`, dan wrapper ber-`key={id}`.
- `resources/js/Pages/Assets/Index.tsx`, `resources/js/Pages/Penerimaan/Index.tsx`, `resources/js/Pages/AssetMutations/Index.tsx`, `resources/js/Pages/AssetRequests/Index.tsx`, `resources/js/Pages/AssetReports/Index.tsx`, `resources/js/Pages/Pegawai/Index.tsx` — ganti 8 link `.show` memakai `showHref()` + sinkronisasi query URL pada `Pegawai/Index.tsx`.

---

### Task 1: Core Backend Helper `App\Support\RecordNavigator`

**Files:**
- Create: `app/Support/RecordNavigator.php`
- Test: `tests/Feature/RecordNavigatorTest.php`

**Interfaces:**
- Consumes: `Illuminate\Database\Eloquent\Builder`, `Illuminate\Http\Request`, Laravel `route()`.
- Produces:
  - `RecordNavigator::extractQuery(Request $request, array $allowedKeys, int $defaultPerPage = 15): array` (`array<string, string>`)
  - `RecordNavigator::resolve(Builder $filteredQuery, Builder $fallbackQuery, int $currentId, string $showRoute, string $indexRoute, array $activeQuery, string $labelColumn, string $labelPrefix = '', int $perPage = 15, int $defaultPerPage = 15): array` returning `['prev' => ?['url' => string, 'label' => string], 'next' => ?['url' => string, 'label' => string], 'position' => int, 'total' => int, 'backUrl' => string]`.

- [ ] **Step 1: Create the Pest feature test `tests/Feature/RecordNavigatorTest.php`**

Run: `php artisan make:test --pest RecordNavigatorTest --no-interaction`

Then replace `tests/Feature/RecordNavigatorTest.php` with:

```php
<?php

use App\Models\Asset;
use App\Support\RecordNavigator;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->kec = makeKecamatan();
});

it('resolves first, middle, last, and single record navigation with tooltips and clean urls', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'A.C. Split', 'kode_barang' => '1.3.2.05.01.01.001', 'nomor_register' => 1]);
    $a2 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Komputer PC', 'kode_barang' => '1.3.2.05.01.01.002', 'nomor_register' => 1]);
    $a3 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Meja Kerja', 'kode_barang' => '1.3.2.05.01.01.003', 'nomor_register' => 1]);

    $makeQuery = fn () => Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    $first = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a1->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($first['prev'])->toBeNull()
        ->and($first['next'])->toBe(['url' => route('assets.show', $a2->id), 'label' => 'Komputer PC'])
        ->and($first['position'])->toBe(1)
        ->and($first['total'])->toBe(3)
        ->and($first['backUrl'])->toBe(route('assets.index'));

    $middle = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a2->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($middle['prev'])->toBe(['url' => route('assets.show', $a1->id), 'label' => 'A.C. Split'])
        ->and($middle['next'])->toBe(['url' => route('assets.show', $a3->id), 'label' => 'Meja Kerja'])
        ->and($middle['position'])->toBe(2)
        ->and($middle['total'])->toBe(3);

    $last = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a3->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($last['prev'])->toBe(['url' => route('assets.show', $a2->id), 'label' => 'Komputer PC'])
        ->and($last['next'])->toBeNull()
        ->and($last['position'])->toBe(3)
        ->and($last['total'])->toBe(3);

    $singleQuery = fn () => Asset::query()->whereKey($a1->id)->orderBy('id');
    $single = RecordNavigator::resolve($singleQuery(), $singleQuery(), $a1->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($single['prev'])->toBeNull()
        ->and($single['next'])->toBeNull()
        ->and($single['position'])->toBe(1)
        ->and($single['total'])->toBe(1);
});

it('preserves active filters, applies label prefix, and computes cross-page backUrl', function () {
    $assets = collect();
    for ($i = 1; $i <= 18; $i++) {
        $assets->push(Asset::factory()->create([
            'unit_id' => $this->kec->id,
            'nama_aset' => sprintf('Barang %02d', $i),
            'kode_barang' => sprintf('1.3.2.05.01.02.%03d', $i),
            'nomor_register' => 1,
            'kondisi' => 'baik',
        ]));
    }

    $target = $assets[16]; // position 17 (page 2 with per_page 15)
    $filtered = Asset::query()->where('unit_id', $this->kec->id)->where('kondisi', 'baik')->orderBy('nama_aset')->orderBy('id');
    $fallback = Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    $nav = RecordNavigator::resolve(
        $filtered,
        $fallback,
        $target->id,
        'assets.show',
        'assets.index',
        ['kondisi' => 'baik', 'per_page' => '15'],
        'nama_aset',
        '#',
        perPage: 15,
        defaultPerPage: 15,
    );

    expect($nav['position'])->toBe(17)
        ->and($nav['total'])->toBe(18)
        ->and($nav['prev'])->toBe([
            'url' => route('assets.show', [$assets[15]->id, 'kondisi' => 'baik']),
            'label' => '#Barang 16',
        ])
        ->and($nav['next'])->toBe([
            'url' => route('assets.show', [$assets[17]->id, 'kondisi' => 'baik']),
            'label' => '#Barang 18',
        ])
        ->and($nav['backUrl'])->toBe(route('assets.index', ['kondisi' => 'baik', 'page' => 2]));
});

it('falls back to unfiltered scope when current record no longer matches active filter while keeping filtered backUrl', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset A', 'kondisi' => 'baik', 'kode_barang' => '1.3.2.05.01.03.001', 'nomor_register' => 1]);
    $a2 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset B', 'kondisi' => 'rusak_berat', 'kode_barang' => '1.3.2.05.01.03.002', 'nomor_register' => 1]);

    $filtered = Asset::query()->where('unit_id', $this->kec->id)->where('kondisi', 'rusak_berat')->orderBy('nama_aset')->orderBy('id');
    $fallback = Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    // $a1 is 'baik', so it is absent from the 'rusak_berat' filter.
    $nav = RecordNavigator::resolve(
        $filtered,
        $fallback,
        $a1->id,
        'assets.show',
        'assets.index',
        ['kondisi' => 'rusak_berat'],
        'nama_aset',
    );

    expect($nav['position'])->toBe(1)
        ->and($nav['total'])->toBe(2)
        ->and($nav['prev'])->toBeNull()
        ->and($nav['next'])->toBe([
            'url' => route('assets.show', $a2->id),
            'label' => 'Aset B',
        ])
        ->and($nav['backUrl'])->toBe(route('assets.index', ['kondisi' => 'rusak_berat']));
});

it('returns empty navigation safely when current record is not present even in fallback query', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset A', 'kode_barang' => '1.3.2.05.01.04.001', 'nomor_register' => 1]);
    $emptyQuery = fn () => Asset::query()->whereRaw('1 = 0');

    $nav = RecordNavigator::resolve($emptyQuery(), $emptyQuery(), $a1->id, 'assets.show', 'assets.index', ['kondisi' => 'baik'], 'nama_aset');

    expect($nav)->toBe([
        'prev' => null,
        'next' => null,
        'position' => 0,
        'total' => 0,
        'backUrl' => route('assets.index', ['kondisi' => 'baik']),
    ]);
});

it('extracts only whitelisted scalar non-default query parameters', function () {
    $request = Request::create('/assets/1', 'GET', [
        'search' => 'laptop',
        'kondisi' => '',
        'unit_id' => 'all',
        'per_page' => '15',
        'page' => '3',
        'evil' => 'drop-table',
        'nested' => ['a' => 'b'],
    ]);

    expect(RecordNavigator::extractQuery($request, ['search', 'kondisi', 'unit_id', 'per_page'], defaultPerPage: 15))
        ->toBe(['search' => 'laptop']);

    $customPerPageRequest = Request::create('/assets/1', 'GET', [
        'per_page' => '25',
        'urut' => 'nilai_desc',
    ]);

    expect(RecordNavigator::extractQuery($customPerPageRequest, ['urut', 'per_page'], defaultPerPage: 15))
        ->toBe(['urut' => 'nilai_desc', 'per_page' => '25']);
});
```

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/RecordNavigatorTest.php --compact`
Expected: FAIL (`Class "App\Support\RecordNavigator" not found`).

- [ ] **Step 3: Implement `app/Support/RecordNavigator.php`**

Create `app/Support/RecordNavigator.php`:

```php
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

        foreach ($allowedKeys as $key) {
            if ($key === 'page' || ! $request->query->has($key)) {
                continue;
            }

            $value = $request->query->all()[$key] ?? null;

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
```

- [ ] **Step 4: Run Pint and verify tests pass**

Run: `vendor/bin/pint app/Support/RecordNavigator.php tests/Feature/RecordNavigatorTest.php --format agent; php artisan test tests/Feature/RecordNavigatorTest.php --compact`
Expected: Pint `passed`, 5 passed tests.

- [ ] **Step 5: Commit**

```powershell
git add app/Support/RecordNavigator.php tests/Feature/RecordNavigatorTest.php
git commit -m "feat(nav): add RecordNavigator helper for scoped prev/next record resolution"
```

---

### Task 2: Wire `navigation` Prop & Single-Source Queries on All 6 Controllers

**Files:**
- Modify: `app/Http/Controllers/AssetController.php:53-68`
- Modify: `app/Repositories/Contracts/AssetMutationRepositoryInterface.php:1-14`
- Modify: `app/Repositories/AssetMutationRepository.php:24-48`
- Modify: `app/Http/Controllers/AssetMutationController.php:96-127`
- Modify: `app/Http/Controllers/PenerimaanAsetController.php:37-76,204-229`
- Modify: `app/Http/Controllers/AssetRequestController.php:38-72,103-144`
- Modify: `app/Http/Controllers/AssetReportController.php:35-60,110-134`
- Modify: `app/Repositories/Contracts/PegawaiRepositoryInterface.php:1-21`
- Modify: `app/Repositories/EloquentPegawaiRepository.php:10-20`
- Modify: `app/Http/Controllers/PegawaiController.php:60-93`
- Test: `tests/Feature/RecordNavigationTest.php`

**Interfaces:**
- Consumes: `RecordNavigator::extractQuery()`, `RecordNavigator::resolve()`, `PerPage::resolve()`.
- Produces:
  - `AssetMutationRepositoryInterface::queryForUser(User $user, array $filters = []): Builder`
  - `PegawaiRepositoryInterface::queryVisibleTo(User $user, array $filters = []): Builder`
  - Inertia prop `navigation` (`{ prev, next, position, total, backUrl }`) on all 6 `Show` pages (`Assets/Show`, `Penerimaan/Show`, `AssetMutations/Show`, `AssetRequests/Show`, `AssetReports/Show`, `Pegawai/Show`).

- [ ] **Step 1: Create the Pest feature test `tests/Feature/RecordNavigationTest.php`**

Run: `php artisan make:test --pest RecordNavigationTest --no-interaction`

Write comprehensive tests covering all 6 `Show` pages, filter & sort preservation, RBAC unit isolation (including `?unit_id` tampering), and approve-from-filtered-show fallback:

```php
<?php

use App\Enums\AssetReportStatus;
use App\Enums\AssetReportType;
use App\Enums\AssetRequestStatus;
use App\Enums\AssetRequestType;
use App\Enums\BeritaAcaraStatus;
use App\Enums\Kondisi;
use App\Enums\MutationStatus;
use App\Enums\MutationType;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Pegawai;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan Tembesi');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan Sagulung Kota');
    $this->adminA = userWithRole('admin_kelurahan', $this->kelA);
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->parentCat = AssetCategory::create(['name' => 'Peralatan', 'code' => '02']);
    $this->subCat = AssetCategory::create(['name' => 'Elektronik', 'code' => '01', 'parent_id' => $this->parentCat->id]);
});

it('provides scoped, filter-aware, and sort-aware navigation on Assets/Show', function () {
    $a1 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Kursi Kantor',
        'kondisi' => 'baik',
        'nilai_perolehan' => 500000,
        'kode_barang' => '1.3.2.05.02.01.001',
        'nomor_register' => 1,
    ]);
    $a2 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'AC Split',
        'kondisi' => 'baik',
        'nilai_perolehan' => 4500000,
        'kode_barang' => '1.3.2.05.02.01.002',
        'nomor_register' => 1,
    ]);
    $a3 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Meja Rapat',
        'kondisi' => 'rusak_berat',
        'nilai_perolehan' => 2000000,
        'kode_barang' => '1.3.2.05.02.01.003',
        'nomor_register' => 1,
    ]);
    // Out-of-scope asset from another kelurahan must never appear in prev/next/total
    Asset::factory()->create([
        'unit_id' => $this->kelB->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Aset Kelurahan Lain',
        'kondisi' => 'baik',
        'nilai_perolehan' => 9900000,
        'kode_barang' => '1.3.2.05.02.01.004',
        'nomor_register' => 1,
    ]);

    // Default sort (nama_asc) without query: AC Split (1), Kursi Kantor (2), Meja Rapat (3)
    $this->actingAs($this->adminA)
        ->get(route('assets.show', $a1->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assets/Show')
            ->where('navigation.position', 2)
            ->where('navigation.total', 3)
            ->where('navigation.prev.url', route('assets.show', $a2->id))
            ->where('navigation.prev.label', 'AC Split')
            ->where('navigation.next.url', route('assets.show', $a3->id))
            ->where('navigation.next.label', 'Meja Rapat')
            ->where('navigation.backUrl', route('assets.index'))
        );

    // Filtered + sorted (kondisi=baik, urut=nilai_desc): AC Split (1), Kursi Kantor (2)
    // Also verify ?unit_id tampering to kelB does not leak kelB's assets
    $this->actingAs($this->adminA)
        ->get(route('assets.show', [$a2->id, 'kondisi' => 'baik', 'urut' => 'nilai_desc']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('assets.show', [$a1->id, 'kondisi' => 'baik', 'urut' => 'nilai_desc']))
            ->where('navigation.next.label', 'Kursi Kantor')
            ->where('navigation.backUrl', route('assets.index', ['kondisi' => 'baik', 'urut' => 'nilai_desc']))
        );

    $this->actingAs($this->adminA)
        ->get(route('assets.show', [$a2->id, 'unit_id' => $this->kelB->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.total', 3)
            ->where('navigation.prev', null)
            ->where('navigation.next.label', 'Kursi Kantor')
        );
});

it('provides navigation on Penerimaan/Show respecting status filters and unit scope', function () {
    $ba1 = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-001',
        'tanggal_penerimaan' => '2026-01-10',
        'sumber_perolehan' => 'APBD',
        'unit_id' => $this->kelA->id,
        'created_by' => $this->adminA->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);
    $ba2 = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-002',
        'tanggal_penerimaan' => '2026-01-20',
        'sumber_perolehan' => 'APBD',
        'unit_id' => $this->kelA->id,
        'created_by' => $this->adminA->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);
    // Foreign unit BA must be excluded
    BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-FOREIGN',
        'tanggal_penerimaan' => '2026-01-25',
        'sumber_perolehan' => 'APBD',
        'unit_id' => $this->kelB->id,
        'created_by' => $this->adminKec->id,
        'status' => BeritaAcaraStatus::Submitted,
    ]);

    // Default sort is terbaru: ba2 (1), ba1 (2)
    $this->actingAs($this->adminA)
        ->get(route('penerimaan-aset.show', [$ba2->id, 'status' => 'draft']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Penerimaan/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('penerimaan-aset.show', [$ba1->id, 'status' => 'draft']))
            ->where('navigation.next.label', '#BA-001')
            ->where('navigation.backUrl', route('penerimaan-aset.index', ['status' => 'draft']))
        );
});

it('provides navigation on AssetMutations/Show including fallback when status leaves pending filter', function () {
    $m1 = AssetMutation::create([
        'nomor_mutasi' => 'MUT-001',
        'jenis_mutasi' => MutationType::PenyerahanPegawai,
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-02-01',
        'status' => MutationStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $m2 = AssetMutation::create([
        'nomor_mutasi' => 'MUT-002',
        'jenis_mutasi' => MutationType::PenyerahanPegawai,
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-02-05',
        'status' => MutationStatus::Approved,
        'created_by' => $this->adminA->id,
    ]);

    // Opening an already-approved mutation with stale ?status=pending falls back cleanly to unfiltered default
    $this->actingAs($this->adminA)
        ->get(route('asset-mutations.show', [$m2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetMutations/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('asset-mutations.show', $m1->id))
            ->where('navigation.next.label', '#MUT-001')
            ->where('navigation.backUrl', route('asset-mutations.index', ['status' => 'pending']))
        );
});

it('provides navigation on AssetRequests/Show and AssetReports/Show', function () {
    $req1 = AssetRequest::create([
        'nomor_permohonan' => 'REQ-001',
        'jenis' => AssetRequestType::Unit,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'jumlah' => 2,
        'keterangan' => 'Butuh kursi',
        'status' => AssetRequestStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $req2 = AssetRequest::create([
        'nomor_permohonan' => 'REQ-002',
        'jenis' => AssetRequestType::Unit,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'jumlah' => 1,
        'keterangan' => 'Butuh printer',
        'status' => AssetRequestStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);

    // Default sort is id desc: req2 (1), req1 (2)
    $this->actingAs($this->adminA)
        ->get(route('asset-requests.show', [$req2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetRequests/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.next.url', route('asset-requests.show', [$req1->id, 'status' => 'pending']))
            ->where('navigation.next.label', '#REQ-001')
            ->where('navigation.backUrl', route('asset-requests.index', ['status' => 'pending']))
        );

    $asset = Asset::factory()->create(['unit_id' => $this->kelA->id, 'category_id' => $this->subCat->id, 'kode_barang' => '1.3.2.05.02.09.001', 'nomor_register' => 1]);
    $rep1 = AssetReport::create([
        'nomor_laporan' => 'LAP-001',
        'asset_id' => $asset->id,
        'unit_id' => $this->kelA->id,
        'jenis' => AssetReportType::Rusak,
        'kondisi_baru' => Kondisi::RusakRingan,
        'tanggal_kejadian' => '2026-03-01',
        'kronologi' => 'Rusak ringan',
        'status' => AssetReportStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $rep2 = AssetReport::create([
        'nomor_laporan' => 'LAP-002',
        'asset_id' => $asset->id,
        'unit_id' => $this->kelA->id,
        'jenis' => AssetReportType::Hilang,
        'kondisi_baru' => Kondisi::Hilang,
        'tanggal_kejadian' => '2026-03-05',
        'kronologi' => 'Hilang',
        'status' => AssetReportStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);

    $this->actingAs($this->adminA)
        ->get(route('asset-reports.show', [$rep2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetReports/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.next.url', route('asset-reports.show', [$rep1->id, 'status' => 'pending']))
            ->where('navigation.next.label', '#LAP-001')
            ->where('navigation.backUrl', route('asset-reports.index', ['status' => 'pending']))
        );
});

it('provides filter-aware and unit-scoped navigation on Pegawai/Show with per_page 12 default', function () {
    $p1 = Pegawai::create([
        'nama' => 'Andi Pratama',
        'nip' => '199001012020011001',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelA->id,
    ]);
    $p2 = Pegawai::create([
        'nama' => 'Budi Santoso',
        'nip' => '199102022020011002',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelA->id,
    ]);
    Pegawai::create([
        'nama' => 'Citra Dewi',
        'nip' => '199203032020012003',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pppk',
        'unit_id' => $this->kelA->id,
    ]);
    // Foreign unit pegawai must never appear
    Pegawai::create([
        'nama' => 'Aisyah Kelurahan Lain',
        'nip' => '199304042020012004',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelB->id,
    ]);

    $this->actingAs($this->adminA)
        ->get(route('pegawais.show', [$p1->id, 'status' => 'pns', 'per_page' => 12]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Pegawai/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('pegawais.show', [$p2->id, 'status' => 'pns']))
            ->where('navigation.next.label', 'Budi Santoso')
            ->where('navigation.backUrl', route('pegawais.index', ['status' => 'pns']))
        );
});
```

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/RecordNavigationTest.php --compact`
Expected: FAIL (missing `navigation` Inertia prop on `Assets/Show`, etc.).

- [ ] **Step 3: Wire `AssetController::show()`**

Modify `app/Http/Controllers/AssetController.php`:
- Import `App\Support\RecordNavigator;`
- In `show(Request $request, Asset $asset)`:

```php
    public function show(Request $request, Asset $asset): Response
    {
        Gate::authorize('view', $asset);

        $asset->load(['category.parent', 'unit', 'currentHolder', 'photos', 'histories.user', 'histories.unit']);

        $user = $request->user();
        $activeQuery = RecordNavigator::extractQuery($request, ['search', 'category_id', 'unit_id', 'kondisi', 'urut', 'per_page']);
        $perPage = PerPage::resolve($request);

        return Inertia::render('Assets/Show', [
            'asset' => $asset,
            'kondisiOptions' => Kondisi::options(),
            'can' => [
                'update' => $user->can('update', $asset),
                'printLabel' => $user->can('aset.print-label'),
            ],
            'qr' => $this->qr->forAsset($asset),
            'navigation' => RecordNavigator::resolve(
                $this->assets->queryVisibleTo($user, $activeQuery),
                $this->assets->queryVisibleTo($user, []),
                $asset->id,
                'assets.show',
                'assets.index',
                $activeQuery,
                'nama_aset',
                perPage: $perPage,
            ),
        ]);
    }
```

- [ ] **Step 4: Extract `AssetMutationRepository::queryForUser()` and wire `AssetMutationController::show()`**

Modify `app/Repositories/Contracts/AssetMutationRepositoryInterface.php` to add:
```php
use Illuminate\Database\Eloquent\Builder;
// inside interface:
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AssetMutation>
     */
    public function queryForUser(User $user, array $filters = []): Builder;
```

Modify `app/Repositories/AssetMutationRepository.php`:
```php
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
```

Modify `app/Http/Controllers/AssetMutationController.php` (`show()`): import `RecordNavigator`, extract `$activeQuery = RecordNavigator::extractQuery($request, ['search', 'jenis', 'status', 'urut', 'per_page'])`, and pass `'navigation' => RecordNavigator::resolve($this->repository->queryForUser($user, $activeQuery), $this->repository->queryForUser($user, []), $assetMutation->id, 'asset-mutations.show', 'asset-mutations.index', $activeQuery, 'nomor_mutasi', '#', PerPage::resolve($request))`.

- [ ] **Step 5: Extract `visibleQuery()` and wire `show()` in `PenerimaanAsetController`, `AssetRequestController`, and `AssetReportController`**

In `app/Http/Controllers/PenerimaanAsetController.php`:
- Import `App\Support\RecordNavigator;`
- Extract `private function visibleQuery(User $user, array $filters): Builder` containing the exact `whereIn('unit_id', ...)`, Draft visibility closure, `search`/`status`/`dari`/`sampai` filters, and `ListSort::apply($query, self::SORTS, $filters['urut'] ?? null)`.
- In `index()`: use `$this->visibleQuery($user, $request->only('search', 'status', 'dari', 'sampai', 'urut'))->with(['unit', 'creator', 'items.category', 'approvalRequest'])`.
- In `show()`: pass `'navigation' => RecordNavigator::resolve($this->visibleQuery($user, $activeQuery), $this->visibleQuery($user, []), $beritaAcara->id, 'penerimaan-aset.show', 'penerimaan-aset.index', $activeQuery, 'no_berita_acara', '#', PerPage::resolve($request))` with whitelist `['search', 'status', 'dari', 'sampai', 'urut', 'per_page']`.

In `app/Http/Controllers/AssetRequestController.php`:
- Import `App\Models\User;`, `App\Support\RecordNavigator;`
- Extract `private function visibleQuery(User $user, array $filters): Builder` containing the exact `unitIds`/`binaanIds` scope, `status`, `jenis`, `filter_var($filters['menunggu_pemenuhan'] ?? false, FILTER_VALIDATE_BOOLEAN)`, `search`, and `ListSort::apply($query, self::SORTS, $filters['urut'] ?? null)`.
- In `index()`: use `$this->visibleQuery($user, $request->only('search', 'status', 'jenis', 'menunggu_pemenuhan', 'urut'))->with(['pegawai', 'unit', 'category', 'creator', 'approvalRequest'])`.
- In `show()`: pass `'navigation' => RecordNavigator::resolve($this->visibleQuery($user, $activeQuery), $this->visibleQuery($user, []), $assetRequest->id, 'asset-requests.show', 'asset-requests.index', $activeQuery, 'nomor_permohonan', '#', PerPage::resolve($request))` with whitelist `['search', 'status', 'jenis', 'menunggu_pemenuhan', 'urut', 'per_page']`.

In `app/Http/Controllers/AssetReportController.php`:
- Import `App\Models\User;`, `App\Support\RecordNavigator;`
- Extract `private function visibleQuery(User $user, array $filters): Builder` containing the exact `unitIds` scope, `status`, `jenis`, `search`, and `ListSort::apply($query, self::SORTS, $filters['urut'] ?? null)`.
- In `index()`: use `$this->visibleQuery($user, $request->only('search', 'status', 'jenis', 'urut'))->with(['asset', 'unit', 'creator', 'approvalRequest'])`.
- In `show()`: pass `'navigation' => RecordNavigator::resolve($this->visibleQuery($user, $activeQuery), $this->visibleQuery($user, []), $assetReport->id, 'asset-reports.show', 'asset-reports.index', $activeQuery, 'nomor_laporan', '#', PerPage::resolve($request))` with whitelist `['search', 'status', 'jenis', 'urut', 'per_page']`.

- [ ] **Step 6: Add `PegawaiRepository::queryVisibleTo()` and wire `PegawaiController::show()`**

Modify `app/Repositories/Contracts/PegawaiRepositoryInterface.php` to add:
```php
use Illuminate\Database\Eloquent\Builder;
// inside interface:
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Pegawai>
     */
    public function queryVisibleTo(User $user, array $filters = []): Builder;
```

Modify `app/Repositories/EloquentPegawaiRepository.php`:
```php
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
```

Modify `app/Http/Controllers/PegawaiController.php` (`show()`):
- Import `App\Support\RecordNavigator;`
- Resolve `$pegawaiPerPage`: check `(int) $request->input('per_page')` against `[6, 12, 24, 48]`, default `12`.
- Extract `$activeQuery = RecordNavigator::extractQuery($request, ['search', 'status', 'unit_id', 'per_page'], defaultPerPage: 12);`.
- Pass `'navigation' => RecordNavigator::resolve($this->pegawais->queryVisibleTo($request->user(), $activeQuery), $this->pegawais->queryVisibleTo($request->user(), []), $pegawai->id, 'pegawais.show', 'pegawais.index', $activeQuery, 'nama', perPage: $pegawaiPerPage, defaultPerPage: 12)`.

- [ ] **Step 7: Run Pint & feature tests to verify GREEN**

Run: `vendor/bin/pint --dirty --format agent; php artisan test tests/Feature/RecordNavigatorTest.php tests/Feature/RecordNavigationTest.php --compact`
Expected: Pint `passed`, all tests PASS (0 failures).

- [ ] **Step 8: Commit**

```powershell
git add app/Http/Controllers/AssetController.php app/Http/Controllers/AssetMutationController.php app/Http/Controllers/PenerimaanAsetController.php app/Http/Controllers/AssetRequestController.php app/Http/Controllers/AssetReportController.php app/Http/Controllers/PegawaiController.php app/Repositories/Contracts/AssetMutationRepositoryInterface.php app/Repositories/AssetMutationRepository.php app/Repositories/Contracts/PegawaiRepositoryInterface.php app/Repositories/EloquentPegawaiRepository.php tests/Feature/RecordNavigationTest.php
git commit -m "feat(nav): wire scoped RecordNavigator prop across all 6 Show controllers"
```

---

### Task 3: Shared Frontend Types, `showHref`, `RecordNavigation` Component, & `PageHeader`

**Files:**
- Modify: `resources/js/types/index.d.ts` (append `RecordNavigationItem`, `RecordNavigation`)
- Create: `resources/js/lib/navigation.ts`
- Create: `resources/js/Components/RecordNavigation.tsx`
- Modify: `resources/js/Components/PageHeader.tsx:1-54`

**Interfaces:**
- Consumes: `Button` (`@/Components/ui/base/buttons/button`), `Tooltip` (`@/Components/ui/base/tooltip/tooltip`), `ChevronLeft`/`ChevronRight` (`@untitledui/icons`), global `route()`.
- Produces:
  - `RecordNavigationItem` & `RecordNavigation` types in `@/types`
  - `showHref(routeName: string, id: number | string, query?: Record<string, string | number | boolean | null | undefined>, defaultPerPage?: number): string` in `@/lib/navigation`
  - `RecordNavigation` default export component in `@/Components/RecordNavigation`
  - `PageHeader` optional prop `navigation?: RecordNavigation | null`

- [ ] **Step 1: Add `RecordNavigation` types to `resources/js/types/index.d.ts`**

Append to `resources/js/types/index.d.ts`:

```ts
export interface RecordNavigationItem {
    url: string;
    label: string;
}

export interface RecordNavigation {
    prev: RecordNavigationItem | null;
    next: RecordNavigationItem | null;
    position: number;
    total: number;
    backUrl: string;
}
```

- [ ] **Step 2: Create `resources/js/lib/navigation.ts`**

```ts
export function showHref(
    routeName: string,
    id: number | string,
    query?: Record<string, string | number | boolean | null | undefined>,
    defaultPerPage = 15,
): string {
    if (!query) {
        return route(routeName, id);
    }

    const params: Record<string, string> = {};

    for (const [key, value] of Object.entries(query)) {
        if (key === 'page' || value === null || value === undefined || value === false) {
            continue;
        }

        const stringValue = String(value).trim();

        if (stringValue === '' || stringValue === 'all') {
            continue;
        }

        if (key === 'per_page' && Number(stringValue) === defaultPerPage) {
            continue;
        }

        params[key] = stringValue;
    }

    const baseUrl = route(routeName, id);
    const search = new URLSearchParams(params).toString();

    return search ? `${baseUrl}?${search}` : baseUrl;
}
```

- [ ] **Step 3: Create `resources/js/Components/RecordNavigation.tsx`**

```tsx
import { Button } from '@/Components/ui/base/buttons/button';
import { Tooltip } from '@/Components/ui/base/tooltip/tooltip';
import { RecordNavigation as RecordNavigationData } from '@/types';
import { ChevronLeft, ChevronRight } from '@untitledui/icons';

interface RecordNavigationProps {
    navigation?: RecordNavigationData | null;
}

export default function RecordNavigation({ navigation }: RecordNavigationProps) {
    if (!navigation || navigation.total < 1) {
        return null;
    }

    return (
        <nav aria-label="Navigasi antar data" className="inline-flex shrink-0 items-center gap-1.5 print:hidden">
            {navigation.prev ? (
                <Tooltip title="Sebelumnya" description={navigation.prev.label} placement="bottom" arrow delay={250}>
                    <Button
                        color="secondary"
                        size="xs"
                        iconLeading={ChevronLeft}
                        href={navigation.prev.url}
                        aria-label={`Sebelumnya: ${navigation.prev.label}`}
                    >
                        <span className="hidden sm:inline">Sebelumnya</span>
                    </Button>
                </Tooltip>
            ) : (
                <Button
                    color="secondary"
                    size="xs"
                    iconLeading={ChevronLeft}
                    isDisabled
                    aria-label="Tidak ada data sebelumnya"
                >
                    <span className="hidden sm:inline">Sebelumnya</span>
                </Button>
            )}

            <span
                className="min-w-[3.25rem] text-center text-xs font-medium tabular-nums text-slate-500"
                aria-live="polite"
            >
                {navigation.position} / {navigation.total}
            </span>

            {navigation.next ? (
                <Tooltip title="Selanjutnya" description={navigation.next.label} placement="bottom" arrow delay={250}>
                    <Button
                        color="secondary"
                        size="xs"
                        iconTrailing={ChevronRight}
                        href={navigation.next.url}
                        aria-label={`Selanjutnya: ${navigation.next.label}`}
                    >
                        <span className="hidden sm:inline">Selanjutnya</span>
                    </Button>
                </Tooltip>
            ) : (
                <Button
                    color="secondary"
                    size="xs"
                    iconTrailing={ChevronRight}
                    isDisabled
                    aria-label="Tidak ada data selanjutnya"
                >
                    <span className="hidden sm:inline">Selanjutnya</span>
                </Button>
            )}
        </nav>
    );
}
```

- [ ] **Step 4: Integrate optional `navigation` slot into `resources/js/Components/PageHeader.tsx`**

Update `resources/js/Components/PageHeader.tsx`:

```tsx
import RecordNavigation from '@/Components/RecordNavigation';
import { RecordNavigation as RecordNavigationData } from '@/types';
import { Link } from '@inertiajs/react';
import { ChevronRight } from '@untitledui/icons';
import { Fragment, ReactNode } from 'react';

export interface Crumb {
    label: string;
    href?: string;
}

export default function PageHeader({
    crumbs,
    title,
    badges,
    actions,
    navigation,
}: {
    crumbs: Crumb[];
    title: string;
    badges?: ReactNode;
    actions?: ReactNode;
    navigation?: RecordNavigationData | null;
}) {
    return (
        <div className="space-y-1.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-xs text-slate-500">
                    <Link href={route('dashboard')} className="hover:text-blue-700">
                        Home
                    </Link>
                    {crumbs.map((crumb) => (
                        <Fragment key={crumb.label}>
                            <ChevronRight className="size-3 text-slate-400" aria-hidden="true" />
                            {crumb.href ? (
                                <Link href={crumb.href} className="hover:text-blue-700">
                                    {crumb.label}
                                </Link>
                            ) : (
                                <span className="font-medium text-slate-800" aria-current="page">
                                    {crumb.label}
                                </span>
                            )}
                        </Fragment>
                    ))}
                </nav>
                <RecordNavigation navigation={navigation} />
            </div>

            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900">{title}</h1>
                    {badges}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-3">{actions}</div>}
            </div>
        </div>
    );
}
```

- [ ] **Step 5: Verify TypeScript & ESLint**

Run: `npx tsc --noEmit; Write-Output "TSC_EXIT=$LASTEXITCODE"; npx eslint resources/js/lib/navigation.ts resources/js/Components/RecordNavigation.tsx resources/js/Components/PageHeader.tsx --rule 'prettier/prettier: off' --format compact; Write-Output "ESLINT_EXIT=$LASTEXITCODE"`
Expected: `TSC_EXIT=0`, `ESLINT_EXIT=0`.

- [ ] **Step 6: Commit**

```powershell
git add resources/js/types/index.d.ts resources/js/lib/navigation.ts resources/js/Components/RecordNavigation.tsx resources/js/Components/PageHeader.tsx
git commit -m "feat(ui): add RecordNavigation component, showHref helper, and PageHeader top slot"
```

---

### Task 4: Wire All 6 `Show.tsx` Pages (`navigation`, `backUrl`, & Keyed State Reset)

**Files:**
- Modify: `resources/js/Pages/Assets/Show.tsx`
- Modify: `resources/js/Pages/Penerimaan/Show.tsx`
- Modify: `resources/js/Pages/AssetMutations/Show.tsx`
- Modify: `resources/js/Pages/AssetRequests/Show.tsx`
- Modify: `resources/js/Pages/AssetReports/Show.tsx`
- Modify: `resources/js/Pages/Pegawai/Show.tsx`

**Interfaces:**
- Consumes: `RecordNavigation` type (`@/types`), `PageHeader` prop `navigation`.
- Produces: All 6 `Show` pages pass `navigation={navigation}` to `PageHeader`, route their list breadcrumb (and `Kembali` button in `AssetMutations/Show.tsx`) to `navigation.backUrl`, and wrap stateful page bodies with `key={record.id}` so switching records via Inertia SPA resets local state (`activePhoto`, open modals, modal forms) cleanly.

- [ ] **Step 1: Update `resources/js/Pages/Assets/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps` (importing `RecordNavigation` from `@/types`).
- Extract the stateful body into `function AssetShowContent({ asset, kondisiOptions, can, qr, navigation }: ShowProps)` and render `<AssetShowContent key={asset.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Data Aset', href: navigation.backUrl }, { label: 'Detail Aset' }]}`
  - `navigation={navigation}`

- [ ] **Step 2: Update `resources/js/Pages/Penerimaan/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps`.
- Extract stateful body into `function PenerimaanShowContent(props: ShowProps)` and render `<PenerimaanShowContent key={props.beritaAcara.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Penerimaan Aset', href: navigation.backUrl }, { label: 'Detail' }]}`
  - `navigation={navigation}`

- [ ] **Step 3: Update `resources/js/Pages/AssetMutations/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps`.
- Extract stateful body into `function AssetMutationShowContent(props: ShowProps)` and render `<AssetMutationShowContent key={props.mutation.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Mutasi Aset', href: navigation.backUrl }, { label: 'Detail' }]}`
  - `navigation={navigation}`
- Update the `Kembali` button in `actions`: `href={navigation.backUrl}`.

- [ ] **Step 4: Update `resources/js/Pages/AssetRequests/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps`.
- Extract stateful body into `function AssetRequestShowContent(props: ShowProps)` and render `<AssetRequestShowContent key={props.assetRequest.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Permohonan Aset', href: navigation.backUrl }, { label: 'Detail' }]}`
  - `navigation={navigation}`

- [ ] **Step 5: Update `resources/js/Pages/AssetReports/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps`.
- Extract stateful body into `function AssetReportShowContent(props: ShowProps)` and render `<AssetReportShowContent key={props.report.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Lapor Rusak/Hilang', href: navigation.backUrl }, { label: 'Detail' }]}`
  - `navigation={navigation}`

- [ ] **Step 6: Update `resources/js/Pages/Pegawai/Show.tsx`**
- Add `navigation: RecordNavigation;` to `ShowProps`.
- Extract stateful body into `function PegawaiShowContent(props: ShowProps)` and render `<PegawaiShowContent key={props.pegawai.id} {...props} />` from `export default function Show(props: ShowProps)`.
- On `PageHeader`:
  - `crumbs={[{ label: 'Data Pegawai', href: navigation.backUrl }, { label: 'Detail Pegawai' }]}`
  - `navigation={navigation}`

- [ ] **Step 7: Verify TypeScript & ESLint on all 6 `Show.tsx` files**

Run: `npx tsc --noEmit; Write-Output "TSC_EXIT=$LASTEXITCODE"; npx eslint resources/js/Pages/Assets/Show.tsx resources/js/Pages/Penerimaan/Show.tsx resources/js/Pages/AssetMutations/Show.tsx resources/js/Pages/AssetRequests/Show.tsx resources/js/Pages/AssetReports/Show.tsx resources/js/Pages/Pegawai/Show.tsx --rule 'prettier/prettier: off' --format compact; Write-Output "ESLINT_EXIT=$LASTEXITCODE"`
Expected: `TSC_EXIT=0`, `ESLINT_EXIT=0`.

- [ ] **Step 8: Commit**

```powershell
git add resources/js/Pages/Assets/Show.tsx resources/js/Pages/Penerimaan/Show.tsx resources/js/Pages/AssetMutations/Show.tsx resources/js/Pages/AssetRequests/Show.tsx resources/js/Pages/AssetReports/Show.tsx resources/js/Pages/Pegawai/Show.tsx
git commit -m "feat(ui): wire RecordNavigation, backUrl, and keyed state reset across all 6 Show pages"
```

---

### Task 5: Wire All 6 `Index.tsx` Detail Links, Sync `Pegawai/Index.tsx` URL State, & Final Verification

**Files:**
- Modify: `resources/js/Pages/Assets/Index.tsx:300-335`
- Modify: `resources/js/Pages/Penerimaan/Index.tsx:18-22,184-195`
- Modify: `resources/js/Pages/AssetMutations/Index.tsx:199-210`
- Modify: `resources/js/Pages/AssetRequests/Index.tsx:18-22,170-180`
- Modify: `resources/js/Pages/AssetReports/Index.tsx:17-22,165-176`
- Modify: `resources/js/Pages/Pegawai/Index.tsx:34-90,195-225`

**Interfaces:**
- Consumes: `showHref()` from `@/lib/navigation`.
- Produces: All 8 detail links across the 6 `Index` pages carry active list filters/sort/per_page to `Show`; `Pegawai/Index.tsx` reads initial query string (`search`, `status`, `unit_id`, `per_page`, `page`) and keeps the URL synchronized via `window.history.replaceState`.

- [ ] **Step 1: Update detail links in 5 server-paginated `Index.tsx` pages**
- Import `{ showHref }` from `@/lib/navigation` in each of:
  - `resources/js/Pages/Assets/Index.tsx`: replace both `route('assets.show', asset.id)` (lines 301 & 330) with `showHref('assets.show', asset.id, filters)`.
  - `resources/js/Pages/Penerimaan/Index.tsx`: add `per_page?: number` to `IndexProps['filters']`; replace `route('penerimaan-aset.show', ba.id)` (line 190) with `showHref('penerimaan-aset.show', ba.id, filters)`.
  - `resources/js/Pages/AssetMutations/Index.tsx`: replace `route('asset-mutations.show', mutation.id)` (line 205) with `showHref('asset-mutations.show', mutation.id, filters)`.
  - `resources/js/Pages/AssetRequests/Index.tsx`: add `per_page?: number` to `IndexProps['filters']`; replace `route('asset-requests.show', r.id)` (line 176) with `showHref('asset-requests.show', r.id, filters)`.
  - `resources/js/Pages/AssetReports/Index.tsx`: add `per_page?: number` to `IndexProps['filters']`; replace `route('asset-reports.show', r.id)` (line 171) with `showHref('asset-reports.show', r.id, filters)`.

- [ ] **Step 2: Sync URL query params & update detail links in `resources/js/Pages/Pegawai/Index.tsx`**

Add initial query parser helper right above `export default function Index` in `resources/js/Pages/Pegawai/Index.tsx`:

```ts
function readInitialPegawaiQuery(validUnitIds: Set<string>) {
    const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
    const rawStatus = params.get('status');
    const status: 'all' | 'pns' | 'pppk' = rawStatus === 'pns' || rawStatus === 'pppk' ? rawStatus : 'all';
    const rawUnit = params.get('unit_id') ?? 'all';
    const unit = rawUnit !== 'all' && validUnitIds.has(rawUnit) ? rawUnit : 'all';
    const rawPerPage = Number(params.get('per_page'));
    const perPage = PAGE_SIZE_OPTIONS.includes(rawPerPage) ? rawPerPage : 12;
    const rawPage = Number(params.get('page'));
    const page = Number.isInteger(rawPage) && rawPage > 0 ? rawPage : 1;

    return {
        search: params.get('search') ?? '',
        status,
        unit,
        perPage,
        page,
    };
}
```

Inside `Index`:
- Initialize `searchQuery`, `statusFilter`, `unitFilter`, `itemsPerPage`, `currentPage` from `readInitialPegawaiQuery(new Set(units.map((u) => String(u.id))))` (via lazy `useState` initializers).
- Add a `useEffect` syncing `{ searchQuery, statusFilter, unitFilter, itemsPerPage, safeCurrentPage }` to the browser URL via `window.history.replaceState(window.history.state, '', nextUrl)` whenever any of them change (only appending non-default params: omitting empty `search`, `'all'` status/unit, `per_page === 12`, and `page === 1`).
- Compute `pegawaiQuery = { search: searchQuery, status: statusFilter, unit_id: unitFilter, per_page: itemsPerPage }`.
- Replace both `route('pegawais.show', pegawai.id)` (photo `<Link>` and name `<Link>`) with `showHref('pegawais.show', pegawai.id, pegawaiQuery, 12)`.

- [ ] **Step 3: Full verification suite (Pint, Pest, ESLint, `npm run build`)**

Run:
```powershell
vendor/bin/pint --dirty --format agent; Write-Output "PINT_EXIT=$LASTEXITCODE"
php artisan test tests/Feature/RecordNavigatorTest.php tests/Feature/RecordNavigationTest.php tests/Feature/AssetBrowseTest.php tests/Feature/PenerimaanAsetControllerTest.php tests/Feature/AssetMutationIndexFilterTest.php tests/Feature/AssetRequestControllerTest.php tests/Feature/AssetReportControllerTest.php tests/Feature/PegawaiManagementTest.php --compact; Write-Output "TEST_EXIT=$LASTEXITCODE"
npx eslint resources/js --rule 'prettier/prettier: off' --format compact; Write-Output "ESLINT_EXIT=$LASTEXITCODE"
npm run build; Write-Output "BUILD_EXIT=$LASTEXITCODE"
```
Expected: All 4 commands exit `0` with 0 errors and 0 test failures.

- [ ] **Step 4: Commit**

```powershell
git add resources/js/Pages/Assets/Index.tsx resources/js/Pages/Penerimaan/Index.tsx resources/js/Pages/AssetMutations/Index.tsx resources/js/Pages/AssetRequests/Index.tsx resources/js/Pages/AssetReports/Index.tsx resources/js/Pages/Pegawai/Index.tsx
git commit -m "feat(ui): forward active list filters to Show pages and sync Pegawai Index query state"
```
