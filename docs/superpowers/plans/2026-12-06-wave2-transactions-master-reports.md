# Wave 2: Integritas Transaksional, Master Data, Laporan & Bulk Import/Export — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `executing-plans` to implement this plan task-by-task using strict TDD (`test-driven-development`) and `verification-before-completion`. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup seluruh celah integritas transaksional, penomoran atomik, integritas master kategori, akurasi & keamanan laporan/dashboard, keandalan bulk import, keamanan cetak label QR, serta kompatibilitas PHP 8.5 & CLI media sesuai Spec Wave 2 dan DDR-07 s.d. DDR-13.

**Architecture:** Perubahan terisolasi pada 10 task bertahap di branch `fix/wave2-transactions-master-reports` (di atas `staging`): 1 migrasi baru (`document_sequences`) + 1 helper `App\Support\DocumentSequence`, perbaikan FormRequest/Controller/Service/Effect/Importer/Excel writer, perbaikan 5 komponen UI terkait, dan test Pest untuk setiap bug/keputusan desain.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia.js v2, React 19, TypeScript 5, PhpSpreadsheet, Spatie Permission v8.3, Pest v5.2, Laravel Pint.

**Spec & DDR References:**
- Spec: `docs/superpowers/specs/2026-12-06-wave2-transactions-master-reports-design.md`
- DDR: `docs/superpowers/decisions/2026-12-06-wave2-transactions-master-reports-ddr.md` (`DDR-07`–`DDR-13`)

---

### Task 1: Label QR CSRF (`C1`), Print Ticket Permission Re-check (`M10`), & `can.printLabel` Gating

**Files:**
- Modify: `resources/views/app.blade.php:3-18`
- Modify: `resources/js/Components/PrintLabelModal.tsx:18-74`
- Modify: `app/Http/Controllers/AssetLabelController.php:44-59`
- Modify: `app/Http/Controllers/AssetController.php:53-65`
- Modify: `resources/js/Pages/Assets/Show.tsx:10-20, 75-85`
- Test: `tests/Feature/Wave2LabelSecurityTest.php`

**Interfaces:**
- Produces: `<meta name="csrf-token">` in root Blade template; live `aset.print-label` re-check & empty-asset 404 in `AssetLabelController::printTicket()`; `can.printLabel` prop on `Assets/Show`; inline error handling on 403/422 in `PrintLabelModal.tsx`.

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2LabelSecurityTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2LabelSecurityTest`

Cover:
1. Root HTML response (`GET /login`) renders `<meta name="csrf-token" content="...">`.
2. `AssetLabelController::printTicket()` returns `403` if user's `aset.print-label` permission is revoked *after* preparing a valid ticket.
3. `AssetLabelController::printTicket()` returns `404` if all assets in the ticket were deleted before printing.
4. `GET /assets/{asset}` exposes `can.printLabel = true` when user has `aset.print-label` and `false` when revoked.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2LabelSecurityTest.php --compact`
Expected: FAIL on all 4 tests.

- [ ] **Step 3: Implement changes**
- `resources/views/app.blade.php`: add `<meta name="csrf-token" content="{{ csrf_token() }}">` inside `<head>`.
- `app/Http/Controllers/AssetLabelController.php`:
  - In `printTicket()`: add `abort_unless($request->user()->can('aset.print-label'), 403);` before cache lookup, and `abort_if($assets->isEmpty(), 404);` after `findMany()`.
- `app/Http/Controllers/AssetController.php`:
  - In `show()`: add `'printLabel' => $request->user()->can('aset.print-label')` to `'can'`.
- `resources/js/Pages/Assets/Show.tsx`:
  - Add `printLabel: boolean` to `ShowProps['can']` and wrap *"Cetak Label QR"* button with `{can.printLabel && (...)}`.
- `resources/js/Components/PrintLabelModal.tsx`:
  - Add `errorMessage` state. On `!res.ok`, close blank tab `win?.close()`, read JSON `message` (fallback generic message), set `errorMessage`, and **return** (do not open fallback GET tab on 403/422/5xx); only fallback to GET when `fetch()` itself throws a network error, and display `errorMessage` alert inside the modal.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2LabelSecurityTest.php tests/Feature/AssetLabelTest.php tests/Feature/AssetManageTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add resources/views/app.blade.php resources/js/Components/PrintLabelModal.tsx app/Http/Controllers/AssetLabelController.php app/Http/Controllers/AssetController.php resources/js/Pages/Assets/Show.tsx tests/Feature/Wave2LabelSecurityTest.php
git commit -m "fix(labels): add csrf meta tag, recheck print-label on ticket, and gate Assets/Show print button"
```

---

### Task 2: Penomoran Transaksi & Register Atomik (`H13`, DDR-08)

**Files:**
- Create: `database/migrations/2026_12_06_000001_create_document_sequences_table.php` (via `php artisan make:migration`)
- Create: `app/Support/DocumentSequence.php` (via `php artisan make:class`)
- Modify: `app/Services/AssetReportService.php:98-110`
- Modify: `app/Services/AssetRequestService.php:182-186, 267-279`
- Modify: `app/Repositories/EloquentAssetRepository.php:50-66`
- Modify: `app/Services/AssetService.php:60-66, 90-95`
- Modify: `app/Services/PenerimaanAsetEffect.php:35-65`
- Test: `tests/Feature/Wave2SequenceNumberingTest.php`

**Interfaces:**
- Produces: `DocumentSequence::next(string $key, int $existingMax = 0): int`; exact leaf-only `EloquentAssetRepository::maxKodeBarangSuffix(string $prefix): int`.

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2SequenceNumberingTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2SequenceNumberingTest`

Cover:
1. `AssetReportService::create()` rolls cleanly from `LP/{year}/9999` → `LP/{year}/10000` → `LP/{year}/10001` without lexicographic collision.
2. `AssetRequestService::create()` rolls cleanly from `PM/{year}/9999` → `PM/{year}/10000` → `PM/{year}/10001` without lexicographic collision.
3. `AssetRequestService::fulfillUnit()` generates unique `MUT/{nomor}/{seq}` even if a prior mutation was deleted (uses max numeric suffix + `DocumentSequence`).
4. `EloquentAssetRepository::maxKodeBarangSuffix('1.3.2.05')` ignores deeper nested codes (`1.3.2.05.02.04.001`) and only counts direct leaf numeric suffixes (`1.3.2.05.003` → `3`).
5. `DocumentSequence::next()` respects higher pre-existing DB values (e.g. factory-seeded `nomor_register = 41` yields `42`).

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2SequenceNumberingTest.php --compact`
Expected: FAIL (`LP/{year}/10000` duplicate crash, `PM/{year}/10000` duplicate crash, deeper suffix parsed as `2`, missing `DocumentSequence`).

- [ ] **Step 3: Implement migration, `DocumentSequence`, and wire callers**
- Create migration `create_document_sequences_table`: `key` (`string('key', 120)->primary()`), `last_number` (`unsignedBigInteger('last_number')->default(0)`), `timestamps()`.
- Implement `App\Support\DocumentSequence::next(string $key, int $existingMax = 0): int`:
  ```php
  return DB::transaction(function () use ($key, $existingMax): int {
      $now = now();
      DB::table('document_sequences')->insertOrIgnore([
          'key' => $key,
          'last_number' => 0,
          'created_at' => $now,
          'updated_at' => $now,
      ]);

      $row = DB::table('document_sequences')->where('key', $key)->lockForUpdate()->first();
      $next = max((int) ($row?->last_number ?? 0), $existingMax) + 1;

      DB::table('document_sequences')->where('key', $key)->update([
          'last_number' => $next,
          'updated_at' => $now,
      ]);

      return $next;
  });
  ```
- Update `AssetReportService::nextNumber()`: compute `$existingMax` via `orderByRaw('LENGTH(nomor_laporan) DESC')->orderByDesc('nomor_laporan')->value('nomor_laporan')`, extract trailing integer, call `DocumentSequence::next("asset_report:{$year}", $existingMax)`, return `sprintf('LP/%d/%04d', $year, $next)`.
- Update `AssetRequestService::nextNumber()`: same pattern with key `"asset_request:{$year}"`, format `sprintf('PM/%d/%04d', $year, $next)`.
- Update `AssetRequestService::fulfillUnit()`: parse max integer suffix after `"MUT/{$locked->nomor_permohonan}/"` and call `DocumentSequence::next("request_mutation:{$locked->nomor_permohonan}", $existingMax)`.
- Update `EloquentAssetRepository::maxKodeBarangSuffix(string $prefix)`: escape `%`, `_`, `\`, match direct leaf `$rest = substr($kode, strlen($prefix) + 1)` only when `ctype_digit($rest)` (no dots).
- Update `AssetService::create()`/`update()` and `PenerimaanAsetEffect::apply()` to allocate next register/suffix via `DocumentSequence::next("asset_register:{$kodeBarang}", $this->assets->maxRegisterNumber($kodeBarang))` and `DocumentSequence::next("asset_kode_suffix:{$categoryCode}", $this->assets->maxKodeBarangSuffix($categoryCode))`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2SequenceNumberingTest.php tests/Feature/AssetRequestServiceTest.php tests/Feature/AssetReportServiceTest.php tests/Feature/AssetRequestFulfillTest.php tests/Feature/PenerimaanAsetEffectTest.php tests/Feature/AssetManageTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add database/migrations/*create_document_sequences_table.php app/Support/DocumentSequence.php app/Services/AssetReportService.php app/Services/AssetRequestService.php app/Repositories/EloquentAssetRepository.php app/Services/AssetService.php app/Services/PenerimaanAsetEffect.php tests/Feature/Wave2SequenceNumberingTest.php
git commit -m "fix(sequence): add atomic document_sequences table and fix >9999 overflow & leaf suffix parsing (DDR-08)"
```

---

### Task 3: Guard Lintas Workflow `DalamProses` (`C7`, DDR-07), Batas Tanggal (`M3`), & Foto `AssetReport`

**Files:**
- Modify: `app/Http/Controllers/AssetReportController.php:67-73`
- Modify: `app/Services/AssetReportService.php:25-75`
- Modify: `app/Services/AssetReportEffect.php:16-56`
- Modify: `app/Models/AssetMutation.php:128-137`
- Modify: `app/Http/Requests/StoreAssetReportRequest.php:20-31`
- Modify: `app/Http/Requests/StoreAssetMutationRequest.php:20-34`
- Modify: `app/Http/Requests/StoreBeritaAcaraRequest.php:20-35`
- Modify: `tests/Feature/AssetReportServiceTest.php:68-72` (update superseded test per DDR-07)
- Test: `tests/Feature/Wave2CrossWorkflowIntegrityTest.php`

- [ ] **Step 1: Update `AssetReportServiceTest.php:68-72` & create `tests/Feature/Wave2CrossWorkflowIntegrityTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2CrossWorkflowIntegrityTest`

Cover:
1. `GET /asset-reports/create` omits assets with `status = dalam_proses`.
2. `AssetReportService::create()` rejects assets with `status = dalam_proses` (and updated `AssetReportServiceTest:68`).
3. `AssetReportEffect::apply()` rejects applying a pending report if the asset has entered `dalam_proses`, and is idempotent if report is already `approved`.
4. `AssetMutation::release()` only restores assets whose status is `dalam_proses` (does not overwrite non-`dalam_proses` rows).
5. `StoreAssetReportRequest`, `StoreAssetMutationRequest`, and `StoreBeritaAcaraRequest` reject dates before `1900-01-01` (e.g. `0202-05-01`) and future dates (e.g. `2999-01-01`).
6. `AssetReportService::create()` generates thumbnails for uploaded photos and cleans up uploaded files if transaction rolls back.

- [ ] **Step 2: Run tests to verify RED**

Run: `php artisan test tests/Feature/Wave2CrossWorkflowIntegrityTest.php tests/Feature/AssetReportServiceTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `AssetReportController::create()`: add `->where('status', AssetStatus::Aktif)` to eligible assets query.
- `AssetReportService::create()`: check `$asset->status !== AssetStatus::Aktif` (throw `InvalidArgumentException`); wrap upload+DB in `$storedPaths` tracking + `catch (\Throwable)` cleanup (deleting files & thumbnails on rollback), and call `app(ThumbnailService::class)->generate($path)` after storing each photo.
- `AssetReportEffect::apply()`: lock `$approvable` via `AssetReport::whereKey($approvable->id)->lockForUpdate()->firstOrFail()`, check `$locked->status === AssetReportStatus::Pending`, check `$asset->status !== AssetStatus::Aktif` (throw `InvalidArgumentException`).
- `AssetMutation::release()`: add `->where('status', AssetStatus::DalamProses)` before `->update(['status' => AssetStatus::Aktif])`.
- Date rules (`M3`): add `'after_or_equal:1900-01-01'` to `StoreAssetReportRequest::rules()['tanggal_kejadian']`; add `'after_or_equal:1900-01-01', 'before_or_equal:today'` to `StoreAssetMutationRequest::rules()['tanggal_mutasi']` and `StoreBeritaAcaraRequest::rules()['tanggal_penerimaan']` (plus clear Indonesian validation messages).

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2CrossWorkflowIntegrityTest.php tests/Feature/AssetReportServiceTest.php tests/Feature/AssetReportControllerTest.php tests/Feature/AssetMutationEndToEndTest.php tests/Feature/PenerimaanAsetControllerTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers/AssetReportController.php app/Services/AssetReportService.php app/Services/AssetReportEffect.php app/Models/AssetMutation.php app/Http/Requests/StoreAssetReportRequest.php app/Http/Requests/StoreAssetMutationRequest.php app/Http/Requests/StoreBeritaAcaraRequest.php tests/Feature/AssetReportServiceTest.php tests/Feature/Wave2CrossWorkflowIntegrityTest.php
git commit -m "fix(workflow): block incident reports on DalamProses assets (DDR-07) and enforce date bounds (M3)"
```

---

### Task 4: Penerimaan Aset Hardening (`H7`, `H8`, DDR-09) & Safe Media Cleanup (`AssetService`)

**Files:**
- Modify: `app/Http/Requests/StoreBeritaAcaraRequest.php:20-68`
- Modify: `app/Http/Controllers/PenerimaanAsetController.php:118-243`
- Modify: `app/Services/PenerimaanAsetEffect.php:17-87`
- Modify: `app/Services/AssetService.php:38-117`
- Modify: `resources/js/Pages/Penerimaan/Show.tsx`
- Modify: `resources/js/types/index.d.ts:170-190`
- Test: `tests/Feature/Wave2PenerimaanHardeningTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2PenerimaanHardeningTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2PenerimaanHardeningTest`

Cover:
1. `StoreBeritaAcaraRequest` rejects `kondisi_awal = hilang`, `jumlah_unit > 500`, total `jumlah_unit > 1000`, `nilai_per_unit > 9999999999999`, `no_berita_acara > 90 chars`, and `> 10 dokumen` files.
2. `PenerimaanAsetController::create()` omits `hilang` from `kondisiOptions` (3 options only).
3. `PenerimaanAsetController::show()` includes eager-loaded `photos` in Inertia props.
4. `PenerimaanAsetEffect::apply()` resolves pre-existing `assets.no_dokumen` collision (`BA/COL/001-001` already exists -> generates `-002`, `-003`) without crashing 500, and rejects `kondisi_awal = hilang` or already-applied `asset_ids`.
5. `PenerimaanAsetController::destroy()` deletes both document file and thumbnail after DB commit, and rejects deleting a non-draft BA cleanly.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2PenerimaanHardeningTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `StoreBeritaAcaraRequest`:
  - `no_berita_acara` `max:90`, `items` `max:100`, `items.*.jumlah_unit` `max:500`, `items.*.nilai_per_unit` `max:9999999999999`, `items.*.kondisi_awal` in `[Baik, RusakRingan, RusakBerat]`, `dokumen` `max:10`.
  - Add `after()` validating total `array_sum(array_column($items, 'jumlah_unit')) <= 1000`.
- `PenerimaanAsetController`:
  - `formOptions()`: exclude `Kondisi::Hilang` from `kondisiOptions`.
  - `show()`: add `'photos'` to `$beritaAcara->load([...])`.
  - `store()` / `update()` / `destroy()`: lock `$beritaAcara` with `lockForUpdate()` inside `DB::transaction()` (for `update`/`destroy`) and verify `status === BeritaAcaraStatus::Draft`; collect removed paths inside transaction and delete physical files + thumbnails ONLY after transaction succeeds; collect newly stored paths and delete them in `catch` if transaction fails; generate thumbnails for image documents (skip `.pdf`).
- `PenerimaanAsetEffect`:
  - Eager-load `items.category`; reject `kondisi_awal === Kondisi::Hilang` and skip/guard non-null `asset_ids`.
  - For each generated asset, find next unused `no_dokumen` starting at `$noDokumenSeq` (`while (Asset::where('no_dokumen', $candidate)->exists()) { $noDokumenSeq++; ... }`) so existing assets never trigger UNIQUE 500.
- `AssetService`:
  - Track newly stored photo paths in `create()`/`update()` and clean up files + thumbnails in `catch` if transaction fails.
- `resources/js/Pages/Penerimaan/Show.tsx` & `resources/js/types/index.d.ts`:
  - Update `BeritaAcaraPenerimaan['photos']` type to `AssetPhoto[]`.
  - Render `catatan` row when present, category + kondisi badge per item, and a **"Dokumen Pendukung"** card listing `beritaAcara.photos` (image preview thumbnail/link for images, clickable file link for PDFs).

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2PenerimaanHardeningTest.php tests/Feature/PenerimaanAsetControllerTest.php tests/Feature/PenerimaanAsetEffectTest.php tests/Feature/PenerimaanAsetLifecycleTest.php tests/Feature/AssetManageTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Requests/StoreBeritaAcaraRequest.php app/Http/Controllers/PenerimaanAsetController.php app/Services/PenerimaanAsetEffect.php app/Services/AssetService.php resources/js/Pages/Penerimaan/Show.tsx resources/js/types/index.d.ts tests/Feature/Wave2PenerimaanHardeningTest.php
git commit -m "fix(penerimaan): harden validation caps, draft lock, no_dokumen collision, and show attachments (DDR-09)"
```

---

### Task 5: Mutasi Aset, Permohonan Aset & Hapus Dead Code `AssetMutation::photos` (`H6`, `H9`, `M4`, `M10`, DDR-13)

**Files:**
- Modify: `app/Repositories/AssetMutationRepository.php:24-51`
- Modify: `app/Models/AssetMutation.php:93-106`
- Modify: `app/Http/Controllers/AssetMutationController.php:100-128`
- Modify: `app/Services/AssetMutationService.php:50-95, 136-149`
- Modify: `app/Services/AssetMutationEffect.php:21-79`
- Modify: `app/Services/AssetRequestService.php:105-125, 205-225, 250-265`
- Modify: `resources/js/Pages/AssetMutations/Show.tsx`
- Modify: `resources/js/types/index.d.ts:205-220`
- Test: `tests/Feature/Wave2MutationAndRequestIntegrityTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2MutationAndRequestIntegrityTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2MutationAndRequestIntegrityTest`

Cover:
1. `GET /asset-mutations` eager-loads `items.asset` (`items.0.asset.nama_aset` present in Inertia props — `H6`).
2. `AssetMutationService::submit()` rejects no-op `Internal` mutation where `target_holder_id === $asset->current_holder_id`, and rejects non-existent `target_holder_id` (`M4`).
3. `AssetMutationEffect::apply()` rejects approval if target holder was moved to another unit or deleted before approval (`Internal`), and uses fallback text on `Pengembalian` when previous holder was deleted (`M4`).
4. `AssetRequestService::eligibleAssets()` & `fulfillUnit()` exclude and reject assets currently held by an employee (`current_holder_id !== null`) (`H9`).
5. `AssetRequestService::close()` succeeds safely even if `$approval` is `null`, and `super-admin` (`all` scope, `unit_id = null`) can fulfill/close unit requests.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2MutationAndRequestIntegrityTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `AssetMutationRepository`: change `'items'` to `'items.asset'` in `paginateForUser()`; remove unused `findById()`.
- Remove `photos()` from `AssetMutation.php`, `'photos'` eager-load from `AssetMutationController::show()`, dead gallery/lightbox & `photos` type from `AssetMutations/Show.tsx` and `resources/js/types/index.d.ts`. Also inject `ApprovalWorkflowService` in `AssetMutationController::__construct()` and fix `oldHolder` in `AssetMutations/Show.tsx:254-255` so approved mutations never fall back to `asset.current_holder`.
- `AssetMutationService`:
  - In `submit()`: for `MutationType::Internal`, reject `(int) $item['target_holder_id'] === (int) $asset->current_holder_id` with `InvalidArgumentException`.
  - In `assertHoldersBelongToUnit()`: count valid pegawais `Pegawai::whereIn('id', $holderIds)->where('unit_id', $destUnit->id)->count()` and throw if `!== count($holderIds)`.
- `AssetMutationEffect::apply()`:
  - Lock `$approvable` (`AssetMutation::whereKey($approvable->id)->lockForUpdate()->firstOrFail()`) and assert `$locked->status === MutationStatus::Pending`.
  - Eager-load `currentHolder` on locked assets (`->with('currentHolder')`).
  - Re-validate each item's `target_holder_id` against `Pegawai` in `destination_unit_id` (required for `Internal`, validated when non-null for `AntarUnit`).
  - Fallback `$previousHolder = $asset->currentHolder?->nama ?? 'pegawai (terhapus)'`.
- `AssetRequestService`:
  - In `eligibleAssets()`: unconditionally apply `->whereNull('current_holder_id')`.
  - In `assertAssetEligible()`: unconditionally require `$asset->current_holder_id === null`.
  - In `inFulfillScope()`: allow `$user->accessibleUnitIds() === null` for `Unit` requests too.
  - In `close()`: guard `if ($approval !== null)` before calling `$request->creator->notify(...)`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2MutationAndRequestIntegrityTest.php tests/Feature/AssetMutationEndToEndTest.php tests/Feature/AssetMutationHardeningTest.php tests/Feature/PengembalianAsetTest.php tests/Feature/AssetRequestFulfillTest.php tests/Feature/AssetRequestControllerTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Repositories/AssetMutationRepository.php app/Models/AssetMutation.php app/Http/Controllers/AssetMutationController.php app/Services/AssetMutationService.php app/Services/AssetMutationEffect.php app/Services/AssetRequestService.php resources/js/Pages/AssetMutations/Show.tsx resources/js/types/index.d.ts tests/Feature/Wave2MutationAndRequestIntegrityTest.php
git commit -m "fix(mutations,requests): eager-load items.asset, block held-asset unit fulfill, reverify target holders, and remove dead photos (DDR-13)"
```

---

### Task 6: Integritas Master Data Kategori Aset (`H10`)

**Files:**
- Modify: `app/Models/AssetCategory.php:47-89`
- Modify: `app/Repositories/EloquentAssetCategoryRepository.php:38-41`
- Modify: `app/Http/Requests/AssetCategoryRequest.php:22-68`
- Modify: `resources/js/Pages/AssetCategories/Edit.tsx:20-32`
- Test: `tests/Feature/Wave2CategoryIntegrityTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2CategoryIntegrityTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2CategoryIntegrityTest`

Cover:
1. Deleting a subcategory with 0 assets that is referenced by a `BeritaAcaraItem` returns redirect + flash `error` (not 500).
2. Deleting a subcategory with 0 assets that is referenced by an `AssetRequest` returns redirect + flash `error` (not 500).
3. Promoting a subcategory that has an `Asset`, `BeritaAcaraItem`, or `AssetRequest` to a main category (`parent_id = null`) is rejected via HTTP validation (`parent_id` error) AND at model level (`InvalidArgumentException`).
4. Duplicate or malformed `code` (e.g. `'ABC-1'`) is rejected by `AssetCategoryRequest`.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2CategoryIntegrityTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `AssetCategory`:
  - Add `beritaAcaraItems(): HasMany` and `assetRequests(): HasMany`.
  - In `booted()` `saving`: before returning early when `$category->parent_id === null`, check if `$category->exists && $category->getOriginal('parent_id') !== null` and `$category->assets()->exists() || $category->beritaAcaraItems()->exists() || $category->assetRequests()->exists()`; if so, throw `InvalidArgumentException('Subkategori yang sudah digunakan tidak dapat dijadikan kategori utama.')`.
- `EloquentAssetCategoryRepository::hasDependents()`: return `$category->children()->exists() || $category->assets()->exists() || $category->beritaAcaraItems()->exists() || $category->assetRequests()->exists()`.
- `AssetCategoryRequest`:
  - `'code' => ['nullable', 'string', 'max:50', 'regex:/^\d+(\.\d+)*$/', Rule::unique('asset_categories', 'code')->ignore($category?->id)]`.
  - In `after()`: if `$category !== null && $category->parent_id !== null && $this->input('parent_id') === null` and `$category->assets()->exists() || $category->beritaAcaraItems()->exists() || $category->assetRequests()->exists()`, add error on `'parent_id'`.
- `resources/js/Pages/AssetCategories/Edit.tsx`: initialize `code: category.code ?? ''`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2CategoryIntegrityTest.php tests/Feature/AssetCategoryManagementTest.php tests/Feature/AssetCategoryModelTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Models/AssetCategory.php app/Repositories/EloquentAssetCategoryRepository.php app/Http/Requests/AssetCategoryRequest.php resources/js/Pages/AssetCategories/Edit.tsx tests/Feature/Wave2CategoryIntegrityTest.php
git commit -m "fix(categories): guard BA/request dependents on delete, block used subcategory promotion, and validate code"
```

---

### Task 7: Laporan Aset, Laporan Rusak/Hilang, Dashboard & Netralisasi Formula Excel (`H12`, `M7`, `M8`, `M10`, DDR-10, DDR-11)

**Files:**
- Modify: `app/Services/ReportSheetWriter.php:45-85, 180-195`
- Modify: `app/Support/TabularExcel.php:25-65`
- Modify: `app/Services/AssetReportExcel.php:60-130`
- Modify: `app/Services/AssetRecapWorkbook.php:50-109`
- Modify: `app/Http/Controllers/LaporanAsetController.php:52-68`
- Modify: `app/Http/Requests/LaporanRusakHilangRequest.php:20-61`
- Modify: `app/Http/Controllers/LaporanRusakHilangController.php:115-132`
- Modify: `app/Services/DashboardService.php:35-55, 190-210`
- Modify: `tests/Feature/AssetRecapWorkbookTest.php:95-115` (DDR-10 & DDR-11)
- Modify: `tests/Feature/MutationExcelTest.php:56, 110, 145-155` (DDR-11)
- Test: `tests/Feature/Wave2ReportsAndDashboardTest.php`

- [ ] **Step 1: Update `AssetRecapWorkbookTest.php` / `MutationExcelTest.php` & scaffold `tests/Feature/Wave2ReportsAndDashboardTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2ReportsAndDashboardTest`

Cover:
1. `AssetReportExcel` deduplicates `nilai_perolehan` and `nilai_buku` per `asset_id` when the same asset has multiple reports (`RusakRingan` then `RusakBerat`), matching `AssetReportRecapService`, and outputs main category name under `'Kategori'` (DDR-10).
2. `AssetRecapWorkbook` uses header `'Kode Kategori'` in column B and computes totals directly from fetched rows (DDR-10).
3. `ReportSheetWriter` prefixes leading formula characters (`=`, `+`, `-`, `@`) with `'` + `setQuotePrefix(true)`, while `TabularExcel` preserves literal value + enables `setQuotePrefix(true)` (DDR-11).
4. `LaporanRusakHilangRequest` rejects out-of-scope `unit_id` with 422 and rejects `kondisi=baik`; `LaporanRusakHilangController` includes `langkah` in `riwayat_persetujuan`.
5. `DashboardService::antrean()` returns `0` for `laporan_pending`, `mutasi_pending`, `persetujuan_menunggu`, and `permohonan_menunggu_pemenuhan` when user lacks the corresponding permissions, and respects the selected `unit_id` filter.

- [ ] **Step 2: Run tests to verify RED**

Run: `php artisan test tests/Feature/Wave2ReportsAndDashboardTest.php tests/Feature/AssetRecapWorkbookTest.php tests/Feature/MutationExcelTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `ReportSheetWriter`: add private `sanitizeText(string $value): array{0: string, 1: bool}` (detects `/^[\t\r\n ]*[=+\-@]|^[\t\r]/`; returns `["'".$value, true]`), apply to `kop()`, `writeCell()` text values, and `$sheet->getStyle($coord)->setQuotePrefix(true)` when neutralized.
- `TabularExcel`: keep literal value via `DataType::TYPE_STRING`, and when value matches formula prefix regex set `$sheet->getStyle($coord)->setQuotePrefix(true)`.
- `AssetReportExcel`: track `$allSeen = []` and `$approvedSeen = []` keyed by `$r->asset_id`; eager-load `asset.category.parent`; output `$r->asset?->category?->parent?->name ?? $r->asset?->category?->name ?? '-'` in column `'Kategori'`.
- `AssetRecapWorkbook` & `LaporanAsetController::unduh()`: rename column B header to `'Kode Kategori'`; sum `$totalPerolehan` and `$totalBuku` directly inside `daftar()` loop; remove unused `$recap` parameter/call from `unduh()` (keep `build()` backward-compatible or clean signature — check all callers!).
- `LaporanRusakHilangRequest`: copy `after()` `canAccessUnit()` check from `LaporanAsetRequest` and restrict `'kondisi'` to `Rule::in([Kondisi::RusakRingan->value, Kondisi::RusakBerat->value, Kondisi::Hilang->value])`.
- `LaporanRusakHilangController::row()`: add `'langkah' => $a->step_order` in `riwayat_persetujuan`.
- `DashboardService`: pass `$ids` to `antrean($user, $ids)` and gate all 4 counters by permissions (`persetujuan.view && persetujuan.act`, `permohonan.fulfill`, `laporan-insiden.view`, `mutasi.view`) while scoping the `AssetRequest` DB query by unit scope (`$ids` + child kelurahans when kecamatan) before `canFulfill()`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave2ReportsAndDashboardTest.php tests/Feature/AssetReportExcelTest.php tests/Feature/AssetRecapWorkbookTest.php tests/Feature/MutationExcelTest.php tests/Feature/LaporanAsetControllerTest.php tests/Feature/LaporanRusakHilangControllerTest.php tests/Feature/DashboardServiceTest.php tests/Feature/ExportTest.php tests/Feature/ImportExcelTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Services/ReportSheetWriter.php app/Support/TabularExcel.php app/Services/AssetReportExcel.php app/Services/AssetRecapWorkbook.php app/Http/Controllers/LaporanAsetController.php app/Http/Requests/LaporanRusakHilangRequest.php app/Http/Controllers/LaporanRusakHilangController.php app/Services/DashboardService.php tests/Feature/AssetRecapWorkbookTest.php tests/Feature/MutationExcelTest.php tests/Feature/Wave2ReportsAndDashboardTest.php
git commit -m "fix(reports,dashboard): deduplicate report excel totals, rename Kode Kategori, neutralize formulas, and gate dashboard queues (DDR-10, DDR-11)"
```

---

### Task 8: Bulk Import Hardening (`H11`, `M10`, DDR-12)

**Files:**
- Modify: `app/Support/ExcelRows.php:15-83`
- Modify: `app/Services/ImportService.php:82-260`
- Modify: `app/Http/Controllers/ImportController.php:25-85`
- Modify: `app/Imports/AsetImporter.php:60-260`
- Modify: `app/Imports/KategoriImporter.php:29-85`
- Modify: `app/Imports/PegawaiImporter.php:29-48`
- Modify: `resources/js/Pages/Import/Index.tsx:85-100, 155-175`
- Test: `tests/Feature/Wave2ImportHardeningTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave2ImportHardeningTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave2ImportHardeningTest`

Cover:
1. `ImportService::commit()` rewrites `path_hasil` so commit-phase validation/save failures appear in `preview()` and `errorReport()`.
2. `ImportService::validate()` deletes raw `.xlsx` (`$batch->path`) after finishing, and `prune()` atomically claims `SIAP -> KEDALUWARSA` (does not wipe files of a concurrently `MEMPROSES` batch) + cleans aged `SELESAI`/`GAGAL` `path_hasil` files.
3. `AsetImporter` rejects out-of-scope `Unit` BEFORE checking global `(kode_barang, nomor_register)` duplicate (no cross-unit existence oracle).
4. `AsetImporter` handles huge numeric dates (`99999999999`), `< 1` fractional serials (`0.5`), and bare 4-digit year numbers (`2023`) as row errors instead of crashing or silently turning `2023` into `1905-07-15`; rejects `nomor_register > 4294967295`.
5. `AsetImporter` handles blank-register row followed by explicit-register `1` row in the same file consistently during preview (no silent flip at commit); `KategoriImporter` handles child-before-parent rows consistently during preview.
6. `PegawaiImporter` rejects invalid `Email Dinas` format when non-empty.
7. `ExcelRows::read()` does not evaluate formulas (`$calculateFormulas = false`), reading raw cell string safely without throwing calculation exceptions.
8. `ImportController::show()` opens `?batch={id}` owned by user even if older than the latest 20 batches.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave2ImportHardeningTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement changes**
- `ExcelRows`:
  - Add `$maxColumn` bound to `readCell()`.
  - Guard empty `listWorksheetNames($path)`.
  - Pass `$calculateFormulas = false` to `rangeToArray()`.
- `ImportService`:
  - Guard `validate()` on `MEMERIKSA` + active uploader with `import-{$modul}`; wrap `fclose()` in `try/finally`; reconcile `total_baris` with actual non-blank rows processed (if 0, mark `GAGAL`); delete `$batch->path` on disk after writing `path_hasil`.
  - Guard `confirm()` so `path_hasil` must exist on disk.
  - Guard `commit()` on `MEMPROSES` + active uploader with `import-{$modul}`; stream all rows (existing non-`baru` + updated commit-phase results) to `{$hasilPath}.tmp`, `fclose` in `finally`, then atomically replace `$hasilPath`.
  - In `prune()`: atomically update `ImportBatch::whereKey($batch->id)->where('status', ImportBatchStatus::Siap)->update(['status' => ImportBatchStatus::Kedaluwarsa, 'path_hasil' => null]) === 1` BEFORE deleting disk files; separately clean aged `SELESAI`/`GAGAL` `path` & `path_hasil` files (setting `path_hasil = null` without changing status or `prune()`'s expired-SIAP return count so `ImportServiceTest:145` & `ImportControllerTest:126` keep exact expected count!).
  - In `lines()`: guard `fopen`, wrap `fclose()` in `try/finally`, skip null JSON decodes.
- `ImportController`:
  - `show()`: fall back to `ImportBatch::where('user_id', $request->user()->id)->find($batchId)` if not in `$riwayat`.
  - `errors()`: return `back()->with('error', ...)` (or 404) if `path_hasil` is null or missing on disk.
- `AsetImporter`:
  - Check `Unit` scope FIRST (return `RowResult::error` if unit invalid/out-of-scope); then check `(kode_barang, nomor_register)` duplicate (preserving `ImportAsetTest:106` duplicate-before-`no_dokumen` order!); track `$this->autoRegisterNext[$kode]` during `validate()` so blank-register + explicit-register rows in same file match commit behavior.
  - In `parseDate()`: reject `is_nan`/`is_infinite`, `< 1`, `> 73050`, and bare 4-digit year ints `(int) $value == $value && $value >= 1900 && $value <= 2100`; wrap `ExcelDate::excelToDateTimeObject()` in `try/catch (\Throwable)` and normalize in app timezone.
  - In `register()`: reject `(int) $v > 4294967295`.
- `KategoriImporter`:
  - When a child row validates as `baru` and its parent does not exist in DB yet, also record `mb_strtolower($kat).'|'` in `$this->seen` so a later parent-only row in the same file is consistently marked `duplikat` during preview.
- `PegawaiImporter`:
  - When `$email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)`, record error on `'Email Dinas'`.
- `resources/js/Pages/Import/Index.tsx`:
  - Compute `const progressTotal = batch.status === 'memproses' ? Math.max(1, batch.jumlah_baru) : Math.max(1, batch.total_baris);` and use it for the progress bar percentage & counter text.

- [ ] **Step 4: Run targeted tests (including 331-row real spreadsheet test!)**

Run: `php artisan test tests/Feature/Wave2ImportHardeningTest.php tests/Feature/ImportServiceTest.php tests/Feature/ImportAsetTest.php tests/Feature/ImportKategoriTest.php tests/Feature/ImportPegawaiTest.php tests/Feature/ImportControllerTest.php tests/Feature/ImportExcelTest.php tests/Feature/AssetImportSpreadsheetValidationTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Support/ExcelRows.php app/Services/ImportService.php app/Http/Controllers/ImportController.php app/Imports/AsetImporter.php app/Imports/KategoriImporter.php app/Imports/PegawaiImporter.php resources/js/Pages/Import/Index.tsx tests/Feature/Wave2ImportHardeningTest.php
git commit -m "fix(import): persist commit errors to path_hasil, fix prune race, harden date/unit/formula handling (DDR-12)"
```

---

### Task 9: PHP 8.5 & CLI Media Commands (`M1`, `M2`, DDR-13)

**Files:**
- Modify: `app/Services/ThumbnailService.php:14-112`
- Modify: `app/Console/Commands/GenerateThumbnails.php:17-80`
- Modify: `app/Console/Commands/SyncAssetPhotos.php:105-156`
- Modify: `tests/Feature/ThumbnailServiceTest.php`
- Modify: `tests/Feature/GenerateThumbnailsCommandTest.php`
- Modify: `tests/Feature/SyncAssetPhotosCommandTest.php`

- [ ] **Step 1: Update & add failing tests in `ThumbnailServiceTest`, `GenerateThumbnailsCommandTest`, and `SyncAssetPhotosCommandTest`**

Cover:
1. `GenerateThumbnails` skips existing thumbnails when `--force` is NOT passed, and regenerates them when `--force` IS passed; skips non-image attachments (e.g. `.pdf`) cleanly without counting them as failed.
2. `SyncAssetPhotos` rejects an HTML error page returned with HTTP 200 (even with `--overwrite`, existing valid asset photo is NOT deleted!), rejects invalid `drive_id`, and saves PNG/WebP responses with their true extension.
3. Update `SyncAssetPhotosCommandTest` happy-path mock body to genuine JPEG bytes (DDR-13) and remove deprecated `imagedestroy()` from test helpers.

- [ ] **Step 2: Run tests to verify RED**

Run: `php artisan test tests/Feature/ThumbnailServiceTest.php tests/Feature/GenerateThumbnailsCommandTest.php tests/Feature/SyncAssetPhotosCommandTest.php --compact`
Expected: FAIL on `--force` skip & HTML rejection / non-overwrite preservation.

- [ ] **Step 3: Implement changes**
- `ThumbnailService`:
  - Remove `imagedestroy($src)` & `imagedestroy($dst)`.
  - Guard `! function_exists('imagecreatefromstring') || $width <= 0 || $height <= 0`.
  - Add `public function exists(string $originalPath, int $width = self::DEFAULT_SIZE, int $height = self::DEFAULT_SIZE): bool`.
- `GenerateThumbnails`:
  - Use `pluck('path')` / `lazy()` instead of `all()`; filter out non-image extensions (`pdf`, etc.).
  - When `! $this->option('force') && $thumbnails->exists($item['path'])`, skip cleanly (`$skipped++` and report in table).
- `SyncAssetPhotos`:
  - Validate `preg_match('/^[A-Za-z0-9_-]{10,128}$/', (string) ($entry['drive_id'] ?? ''))`.
  - After download, run `$info = @getimagesizefromstring($body)` and map `$info['mime']` against `['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']`. If not valid, increment `$failedCount` and `continue` **before** deleting any existing photos (`--overwrite`) or writing to disk!
  - Save with derived `$ext`, generate thumbnail, then perform `--overwrite` deletion + `AssetPhoto::create()`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/ThumbnailServiceTest.php tests/Feature/GenerateThumbnailsCommandTest.php tests/Feature/SyncAssetPhotosCommandTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Services/ThumbnailService.php app/Console/Commands/GenerateThumbnails.php app/Console/Commands/SyncAssetPhotos.php tests/Feature/ThumbnailServiceTest.php tests/Feature/GenerateThumbnailsCommandTest.php tests/Feature/SyncAssetPhotosCommandTest.php
git commit -m "fix(media): remove PHP 8.5 deprecated imagedestroy, honor --force, and validate image bytes in SyncAssetPhotos (DDR-13)"
```

---

### Task 10: Verifikasi Akhir Wave 2 (Pint, Regresi Wave 2, & Build)

- [ ] **Step 1: Format all modified PHP files on branch with Pint**

Run: `$files = git diff --name-only staging...HEAD -- '*.php'; if ($files) { & vendor/bin/pint @files --format agent }`
Expected: Exit code 0.

- [ ] **Step 2: Run full Wave 2 regression test group**

Run:
```powershell
php artisan test tests/Feature/Wave2LabelSecurityTest.php tests/Feature/Wave2SequenceNumberingTest.php tests/Feature/Wave2CrossWorkflowIntegrityTest.php tests/Feature/Wave2PenerimaanHardeningTest.php tests/Feature/Wave2MutationAndRequestIntegrityTest.php tests/Feature/Wave2CategoryIntegrityTest.php tests/Feature/Wave2ReportsAndDashboardTest.php tests/Feature/Wave2ImportHardeningTest.php tests/Feature/AssetLabelTest.php tests/Feature/AssetReportServiceTest.php tests/Feature/AssetReportControllerTest.php tests/Feature/AssetReportExcelTest.php tests/Feature/AssetRecapWorkbookTest.php tests/Feature/MutationExcelTest.php tests/Feature/LaporanAsetControllerTest.php tests/Feature/LaporanRusakHilangControllerTest.php tests/Feature/DashboardServiceTest.php tests/Feature/PenerimaanAsetControllerTest.php tests/Feature/PenerimaanAsetEffectTest.php tests/Feature/PenerimaanAsetLifecycleTest.php tests/Feature/AssetMutationEndToEndTest.php tests/Feature/AssetMutationHardeningTest.php tests/Feature/PengembalianAsetTest.php tests/Feature/AssetRequestServiceTest.php tests/Feature/AssetRequestFulfillTest.php tests/Feature/AssetRequestControllerTest.php tests/Feature/AssetCategoryManagementTest.php tests/Feature/AssetCategoryModelTest.php tests/Feature/ImportServiceTest.php tests/Feature/ImportAsetTest.php tests/Feature/ImportKategoriTest.php tests/Feature/ImportPegawaiTest.php tests/Feature/ImportControllerTest.php tests/Feature/ImportExcelTest.php tests/Feature/ExportTest.php tests/Feature/AssetImportSpreadsheetValidationTest.php tests/Feature/ThumbnailServiceTest.php tests/Feature/GenerateThumbnailsCommandTest.php tests/Feature/SyncAssetPhotosCommandTest.php --compact
```
Expected: All tests PASS.

- [ ] **Step 3: Verify TypeScript & Vite production build**

Run: `npm run build`
Expected: `tsc` exits 0 and `vite build` succeeds cleanly.

- [ ] **Step 4: Commit Pint diff (if any) & check clean `git status -sb`**
