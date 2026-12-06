# Wave 3: Audit Trail, Kontrak Frontend↔Backend, UX & ESLint Polish — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `executing-plans` to implement this plan task-by-task using strict TDD (`test-driven-development`) for backend/contract changes and `verification-before-completion`. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup seluruh celah audit trail (`M9`), sisa kontrak RBAC/validasi Frontend↔Backend (`H14`), kebocoran memori & bug UX (`M11`, `M12`), serta minor UI & 6 diagnostik ESLint non-Prettier (`L1`) sesuai Spec Wave 3 dan DDR-14 s.d. DDR-18.

**Architecture:** 7 task bertahap di branch `fix/wave3-audit-ui-contracts-polish` (dari `staging` @ `2b107f2`): 1 migrasi data idempoten (`pengaturan.log-aktivitas`), penguatan audit trail & presenter, kontrak controller/FormRequest/CLI, perbaikan komponen dasar (`Input`/`Select`/modal), perbaikan seluruh halaman transaksi/admin/profil/dashboard/import, dan verifikasi akhir (Pint + ESLint 0 non-Prettier + `npm run build` + Pest regression suite).

**Tech Stack:** Laravel 13, PHP 8.5, Inertia.js v2 (`@inertiajs/react` 2.3.28), React 19, TypeScript 5, Spatie Permission v8.3, Spatie Activitylog v5.1, Pest v5.2, Laravel Pint, ESLint.

**Spec & DDR References:**
- Spec: `docs/superpowers/specs/2026-12-06-wave3-audit-ui-contracts-polish-design.md`
- DDR: `docs/superpowers/decisions/2026-12-06-wave3-audit-ui-contracts-polish-ddr.md` (`DDR-14`–`DDR-18`)

---

### Task 1: Audit Trail, `pengaturan.log-aktivitas` & `ActivityLogPresenter` (`M9`, `H14`, DDR-14, DDR-15)

**Files:**
- Create: `database/migrations/2026_12_06_000002_add_log_aktivitas_permission.php` (via `php artisan make:migration`)
- Modify: `database/seeders/PermissionSeeder.php:35-44`
- Modify: `resources/js/lib/permissions.ts`
- Modify: `resources/js/config/navigation.ts:55-65`
- Modify: `app/Http/Controllers/ActivityLogController.php:16-80`
- Modify: `app/Services/ActivityLogPresenter.php:20-310`
- Modify: `app/Models/AssetRequest.php:15-30`
- Modify: `app/Models/Role.php:14-24`
- Modify: `app/Http/Controllers/RoleController.php:50-100`
- Modify: `app/Services/PegawaiService.php:100-115`
- Modify: `app/Services/WorkflowSettingsService.php:70-92`
- Test: `tests/Feature/Wave3AuditTrailTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave3AuditTrailTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave3AuditTrailTest`

Cover:
1. Custom role granted `pengaturan.log-aktivitas` gets `200` on `/pengaturan/log-aktivitas`, and `super-admin` without `pengaturan.log-aktivitas` gets `403` (DDR-14).
2. `GET /pengaturan/log-aktivitas?per_page=25&start_date=invalid-date` respects `per_page=25` in `filters.per_page` & pagination without crashing on malformed date, and includes `'permohonan'` in `modules`.
3. Creating/updating `AssetRequest` logs under `log_name = 'permohonan'`; `ActivityLogPresenter` formats `nomor_permohonan`, `AssetRequestStatus::Fulfilled` (`'Dipenuhi'`), `AssetReportStatus`, and `fulfilled_by`.
4. Updating `Role` attributes (`display_name`, `unit_scope`) & `permissions` logs structured array diff without crashing `ActivityLogPresenter::format()` (DDR-15).
5. `PegawaiService::updateUserAccess()` logs changed `roles` / `direct_permissions` diffs, and does NOT write noisy entries when unchanged (DDR-15).
6. `WorkflowSettingsService::update()` & `reset()` emit `activity('alur')` entries with step diffs readable by `ActivityLogPresenter::format()`.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave3AuditTrailTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement migration, permission wiring, audit logging & `ActivityLogPresenter`**
- Add `'pengaturan.log-aktivitas' => 'Lihat Log Aktivitas'` to `PermissionSeeder::PERMISSION_GROUPS['Pengaturan']` and `resources/js/lib/permissions.ts`.
- Create idempotent data migration `add_log_aktivitas_permission` (`Permission::findOrCreate('pengaturan.log-aktivitas', 'web')`, grant to `super-admin` role if present, forget cached permissions).
- Update `resources/js/config/navigation.ts`: change Log Aktivitas gate from `role: 'super-admin'` to `permission: 'pengaturan.log-aktivitas'`.
- Update `ActivityLogController::index()`:
  - Check `abort_unless($request->user()->can('pengaturan.log-aktivitas'), 403);`.
  - Validate `start_date`/`end_date` as `Y-m-d` (`DateTime::createFromFormat('Y-m-d', $val)`) before applying `whereDate()`.
  - Use `$perPage = PerPage::resolve($request)` on `paginate($perPage)` and return `'per_page' => $perPage` in `filters`.
  - Add `'permohonan' => 'Permohonan Aset'` to `$modules`.
- Update `AssetRequest`: add `LogsActivity` trait & `getActivitylogOptions()` (`useLogName('permohonan')`, `logOnly([...])`, `logOnlyDirty()`, `dontLogEmptyChanges()`).
- Update `Role::getActivitylogOptions()`: expand `logOnly(['name', 'display_name', 'unit_scope', 'unit_head_of', 'description'])`.
- Update `RoleController::store()` & `update()`: compare sorted permission names before vs after `syncPermissions()`; if changed, emit `activity('role')->performedOn($role)->causedBy($request->user())->event('updated')->withChanges(['old' => ['permissions' => $before], 'attributes' => ['permissions' => $after]])->log('updated')`.
- Update `PegawaiService::updateUserAccess()`: compare sorted roles & direct permissions before vs after; if either changed, emit `activity('user')->performedOn($user)->causedBy(auth()->user())->event('updated')->withChanges(['old' => $old, 'attributes' => $new])->log('updated')`.
- Update `WorkflowSettingsService::log()`: emit `activity('alur')->performedOn($workflow)->causedBy($by)->event('updated')->withChanges(['old' => ['steps' => $beforeSteps], 'attributes' => ['steps' => $afterSteps]])->log($event)`.
- Update `ActivityLogPresenter`:
  - Handle `is_array($val)` in `humanizeValue()` cleanly (empty -> `'-'`, structured steps -> readable summary, scalar list -> `implode(', ', ...)`).
  - Add missing `LABELS`, `AssetRequestStatus`, `AssetReportStatus`, `AssetRequestType`, `AssetReportType`, `unit_scope`/`unit_scope_override` mapping, `fulfilled_by` user lookup, `'permohonan' => 'permohonan aset'`, and `$subject->nomor_permohonan` in `resolveTargetName()`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave3AuditTrailTest.php tests/Feature/ActivityLogControllerTest.php tests/Feature/ActivityLogModelEventsTest.php tests/Feature/PermissionCatalogTest.php tests/Feature/PermissionSeederSafetyTest.php tests/Feature/PermissionCatalogSeederTest.php tests/Feature/WorkflowSettingsTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add database/migrations/*add_log_aktivitas_permission.php database/seeders/PermissionSeeder.php resources/js/lib/permissions.ts resources/js/config/navigation.ts app/Http/Controllers/ActivityLogController.php app/Services/ActivityLogPresenter.php app/Models/AssetRequest.php app/Models/Role.php app/Http/Controllers/RoleController.php app/Services/PegawaiService.php app/Services/WorkflowSettingsService.php tests/Feature/Wave3AuditTrailTest.php
git commit -m "fix(audit): add pengaturan.log-aktivitas permission, log role/user/request/workflow changes, and harden ActivityLogPresenter (DDR-14, DDR-15)"
```

---

### Task 2: Backend RBAC/Controller Contracts, Lazy Inertia & FormRequest/CLI Hardening (`H14`, DDR-16, DDR-17)

**Files:**
- Modify: `app/Http/Middleware/HandleInertiaRequests.php:31-70`
- Modify: `app/Http/Controllers/UserController.php:34-210`
- Modify: `app/Http/Controllers/RoleController.php:16-30, 110-125`
- Modify: `app/Http/Controllers/PegawaiController.php:26-115`
- Modify: `app/Http/Controllers/AssetMutationController.php:32-47`
- Modify: `app/Repositories/AssetMutationRepository.php:24-46`
- Modify: `app/Http/Controllers/ProfileController.php:21-54`
- Modify: `app/Http/Requests/RejectApprovalRequest.php`
- Modify: `app/Http/Requests/CancelApprovalRequest.php`
- Modify: `app/Http/Requests/ReassignApprovalRequest.php`
- Modify: `app/Console/Commands/CreateSuperAdmin.php`
- Modify: `app/Http/Requests/CreatePegawaiUserRequest.php`
- Modify: `app/Http/Requests/UpdateUserRequest.php`
- Modify: `app/Http/Requests/ProfileUpdateRequest.php`
- Test: `tests/Feature/Wave3BackendContractsTest.php`

- [ ] **Step 1: Scaffold & write failing tests in `tests/Feature/Wave3BackendContractsTest.php`**

Run: `php artisan make:test --pest --no-interaction Wave3BackendContractsTest`

Cover:
1. `HandleInertiaRequests` shares `auth.user.role_label` using role `display_name` and uses lazy closures (`auth` & `notifications` not evaluated on redirects) (DDR-16).
2. `UserController::index()` exposes per-row `can_manage` (`false` for higher-privilege target like `super-admin`), `show()` gates `can.manageAccess`/`can.toggleStatus`/`can.delete` with `canManage` (and excludes self on toggle/delete), `edit()` omits dead `units` prop, filters `roles`/`permissionGroups` by `covers()`, computes dynamic `roleLocked` via `AccessGuard`, and exposes `canToggleStatus`/`canDelete`/`canEditEmail`/`allowedScopes` (DDR-17).
3. `RoleController::index()` exposes per-row `can_manage` (`false` on `super-admin` for non-super-admin role manager).
4. `PegawaiController::index()` exposes `can.update`, `create()` exposes `defaultUnitId`, `show()` omits `roles` when `!can.createUser` and exposes `can.manageAccess`, `destroy()` redirects to `route('pegawais.index')`.
5. `GET /asset-mutations?status=pending` filters mutations by status while keeping `filters` free of `status` when omitted.
6. `ProfileController::edit()` omits expired sessions older than `config('session.lifetime')` minutes and shares `aktivitasFilter`.
7. Unauthorized callers sending empty payloads to `reject`, `cancel`, and `reassign` endpoints receive **403** (not 302 validation error).
8. `CreateSuperAdmin` rejects malformed email and short `--password=123` (`FAILURE`).
9. `CreatePegawaiUserRequest`, `UpdateUserRequest`, and `ProfileUpdateRequest` normalize mixed-case email to lowercase (`trim` + `mb_strtolower`), and `ProfileUpdateRequest` rejects non-string `current_password` array cleanly.

- [ ] **Step 2: Run test to verify RED**

Run: `php artisan test tests/Feature/Wave3BackendContractsTest.php --compact`
Expected: FAIL.

- [ ] **Step 3: Implement backend changes**
- `HandleInertiaRequests`: wrap `'auth'` and `'notifications'` in closures (`fn () => ...`); add `'role_label' => $user->roles->first()?->display_name ?? $user->roles->first()?->name` to `auth.user`, and `$n->data['message'] ?? ''` fallback.
- `UserController`:
  - `index()`: eager-load `roles.permissions`, add `'can_manage' => $actor->canManage($u)` per user row.
  - `show()`: gate `can.manageAccess`, `can.toggleStatus`, `can.delete` with `$actor->canManage($user)` (and `$user->id !== $actor->id` for `toggleStatus`/`delete`).
  - `edit()`: remove dead `'units'`; filter `roles` by `$actor->covers($r->permissions->pluck('name')->all(), $r->unit_scope) || $r->name === $currentRoleName`; filter `permissionGroups` to permissions covered by `$actor`; pass `'roleLocked' => $user->id === $actor->id && AccessGuard::isHolder($user) && AccessGuard::others([$user->id])->isEmpty()`, `'canToggleStatus' => $user->id !== $actor->id && $actor->can('user.toggle-status')`, `'canDelete' => $user->id !== $actor->id && $actor->can('user.delete')`, `'canEditEmail' => $user->id === $actor->id || $actor->can('user.reset-password')`, `'allowedScopes'` (list of scopes `$actor->covers([], $scope)` allows).
- `RoleController::index()`: pass `'can_manage' => $request->user()->canManageRole($r)` in `rolePayload()`.
- `PegawaiController`: add `'update' => $request->user()->can('pegawai.update')` in `index()`; add `'defaultUnitId' => $request->user()->unit_id` in `create()`; gate `$assignableRoles` in `show()` and add `'manageAccess'`; redirect `destroy()` to `route('pegawais.index')`.
- `AssetMutationController::index()` & `AssetMutationRepository::paginateForUser()`: add `'status'` to `$request->only(...)` and `->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))`.
- `ProfileController::edit()`: query `config('session.table', 'sessions')` with `->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->timestamp)` and pass `'aktivitasFilter' => $filter`.
- `RejectApprovalRequest`, `CancelApprovalRequest`, `ReassignApprovalRequest`: authorize using `ApprovalWorkflowService` (`canAct`/`canCancel`/`canReassign`) against `$this->route('approvalRequest')`, plus `'min:1'` on `step_order`.
- `CreateSuperAdmin`: validate `email` (`required|email|max:255`) & `--password` (`string|min:8`) with `Validator::make()`.
- `CreatePegawaiUserRequest`, `UpdateUserRequest`, `ProfileUpdateRequest`: add `prepareForValidation()` lowercasing/trimming string `email`, add `'lowercase'` & `'max:255'`, compare lowercase emails, and add `'string'` on `current_password` in `ProfileUpdateRequest`.

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave3BackendContractsTest.php tests/Feature/UserControllerTest.php tests/Feature/RoleManagementBackendTest.php tests/Feature/PegawaiManagementTest.php tests/Feature/PegawaiAccessLinkTest.php tests/Feature/AssetMutationIndexFilterTest.php tests/Feature/ApprovalActionControllerTest.php tests/Feature/ApprovalCancelTest.php tests/Feature/ApprovalReassignTest.php tests/Feature/ProfileTest.php tests/Feature/ProfileSessionTest.php tests/Feature/CreateSuperAdminCommandTest.php tests/Feature/UserLoginSecurityTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Middleware/HandleInertiaRequests.php app/Http/Controllers/UserController.php app/Http/Controllers/RoleController.php app/Http/Controllers/PegawaiController.php app/Http/Controllers/AssetMutationController.php app/Repositories/AssetMutationRepository.php app/Http/Controllers/ProfileController.php app/Http/Requests/RejectApprovalRequest.php app/Http/Requests/CancelApprovalRequest.php app/Http/Requests/ReassignApprovalRequest.php app/Console/Commands/CreateSuperAdmin.php app/Http/Requests/CreatePegawaiUserRequest.php app/Http/Requests/UpdateUserRequest.php app/Http/Requests/ProfileUpdateRequest.php tests/Feature/Wave3BackendContractsTest.php
git commit -m "fix(contracts): lazy Inertia share, per-target RBAC props, FormRequest authz, session expiry, and CLI/email validation (DDR-16, DDR-17)"
```

---

### Task 3: Base UI (`Input`, `Select`) & Shared Modals (`AssetSelectModal`, Approval Modals) (`H14`, `M12`, DDR-18)

**Files:**
- Modify: `resources/js/Components/ui/base/input/input.tsx`
- Modify: `resources/js/Components/ui/base/select/select.tsx`
- Modify: `resources/js/Components/AssetSelectModal.tsx`
- Modify: `resources/js/Pages/AssetReports/Create.tsx:220-240`
- Modify: `resources/js/Components/CancelRequestModal.tsx`
- Modify: `resources/js/Components/RejectRequestModal.tsx`
- Modify: `resources/js/Components/ReassignApproverModal.tsx`

- [ ] **Step 1: Update `input.tsx` and `select.tsx`**
- `input.tsx`:
  - Forward `isInvalid` & `isRequired` from `TextField`'s render prop down to `<InputBase>`.
  - Include `type === 'password'` in `hasTrailingIcon` so password inputs receive `pr-9`.
  - Change password toggle `<AriaButton>` from `onClick` to `onPress`.
- `select.tsx`:
  - Destructure `popoverClassName` cleanly out of `...rest`.
  - Forward `isInvalid={state.isInvalid}` to `<Label>` and `<SelectValue>`, styling invalid trigger with red ring (`ring-error_subtle` / focus `ring-error`).

- [ ] **Step 2: Fix `AssetSelectModal.tsx` & memoize caller**
- Use `wasOpenRef` to reset `tempSelected`, `search`, and `page` ONLY when `isOpen` transitions `false -> true`.
- Filter out `disabledIds` when `keys === 'all'`.
- Clamp `safePage = Math.min(page, totalPages)` and pass page-intersected `selectedKeys`.
- Memoize `selectedIds` in `AssetReports/Create.tsx` via `useMemo` and remove redundant close call.

- [ ] **Step 3: Migrate `CancelRequestModal`, `RejectRequestModal`, `ReassignApproverModal` to `useForm` (DDR-18)**
- Replace manual `useState` + `router.post` with `useForm`.
- Display inline server validation errors (`errors.note`, `errors.user_id`, `errors.step_order`).
- Reset & `clearErrors()` when closing.

- [ ] **Step 4: Verify TypeScript compiles cleanly**

Run: `npx tsc --noEmit`
Expected: Exit code 0.

- [ ] **Step 5: Commit**

```powershell
git add resources/js/Components/ui/base/input/input.tsx resources/js/Components/ui/base/select/select.tsx resources/js/Components/AssetSelectModal.tsx resources/js/Pages/AssetReports/Create.tsx resources/js/Components/CancelRequestModal.tsx resources/js/Components/RejectRequestModal.tsx resources/js/Components/ReassignApproverModal.tsx
git commit -m "fix(ui): forward Input/Select invalid states, harden AssetSelectModal, and migrate approval modals to useForm (DDR-18)"
```

---

### Task 4: Form & Halaman Transaksi/Aset (`AssetForm`, `Assets/Index`, `PenerimaanForm`, `AssetMutations/*`, `AssetRequests/Show`) (`H14`, `M11`, `M12`)

**Files:**
- Modify: `resources/js/Pages/Assets/Partials/AssetForm.tsx`
- Modify: `resources/js/Pages/Assets/Index.tsx`
- Modify: `resources/js/Pages/Penerimaan/PenerimaanForm.tsx`
- Modify: `resources/js/Pages/AssetMutations/Create.tsx`
- Modify: `resources/js/Pages/AssetMutations/Index.tsx`
- Modify: `resources/js/Pages/AssetRequests/Show.tsx`

- [ ] **Step 1: Fix `AssetForm.tsx` & `Assets/Index.tsx`**
- `AssetForm.tsx`: manage Blob preview URLs via `useEffect` + `URL.revokeObjectURL` cleanup (`M11`); slice added photos against `Math.max(0, maxPhotos - existingPhotos.length)`; reset `e.target.value = ''`; render wildcard `photos.*` validation errors; include `errorCount` in effect deps (fixes ESLint warning).
- `Assets/Index.tsx`: render row selection checkboxes & bulk bar only when `can.printLabel`.

- [ ] **Step 2: Fix `PenerimaanForm.tsx`**
- Render `errors.items`, `errors.dokumen`, and wildcard `errors['dokumen.*']`.
- Note max 10 files (`Maks. 10 berkas, 5MB per file`) and use `photo.url ?? '/storage/' + photo.path`.

- [ ] **Step 3: Fix `AssetMutations/Create.tsx` & `Index.tsx`**
- `Create.tsx`: coerce `jenis_mutasi` to a valid option whenever `origin_unit_id` switches between `kecamatan` and `kelurahan`; reset `target_holder_id: ''` on all `items` when `destination_unit_id` changes; render `errors.origin_unit_id`, `errors['items.*.asset_id']`, `errors['items.*.catatan']`; add `sameUnit` to both `useMemo` dep arrays (fixes 2 ESLint warnings).
- `Index.tsx`: add `status` filter dropdown (wired to `?status=...`, preserving `per_page`) and update `filters` type.

- [ ] **Step 4: Fix `AssetRequests/Show.tsx`**
- Migrate Close modal to `useForm` and render `errors.note` inline.
- Render `errors.asset_ids` validation error on fulfill section.
- Gate `asset-mutations.show` & `assets.show` links by `mutasi.view` & `aset.view`.

- [ ] **Step 5: Verify `npx tsc --noEmit` & commit**

```powershell
git add resources/js/Pages/Assets/Partials/AssetForm.tsx resources/js/Pages/Assets/Index.tsx resources/js/Pages/Penerimaan/PenerimaanForm.tsx resources/js/Pages/AssetMutations/Create.tsx resources/js/Pages/AssetMutations/Index.tsx resources/js/Pages/AssetRequests/Show.tsx
git commit -m "fix(ui): fix AssetForm blob leak, mutation unit desync, missing form/modal errors, and mutation status filter"
```

---

### Task 5: Halaman Admin & Master (`Users/*`, `Roles/*`, `Pegawai/*`, `WorkflowSettings/Edit`, `AssetCategories/Index`) (`H14`, `M12`, `L1`, DDR-17)

**Files:**
- Modify: `resources/js/Pages/Users/Edit.tsx`
- Modify: `resources/js/Pages/Users/Index.tsx`
- Modify: `resources/js/Pages/Users/Show.tsx`
- Modify: `resources/js/Pages/Roles/Index.tsx`
- Modify: `resources/js/Pages/Roles/Partials/RoleForm.tsx`
- Modify: `resources/js/Pages/Pegawai/Index.tsx`
- Modify: `resources/js/Pages/Pegawai/Create.tsx`
- Modify: `resources/js/Pages/Pegawai/Partials/PegawaiForm.tsx`
- Modify: `resources/js/Pages/Pegawai/Show.tsx`
- Modify: `resources/js/Pages/WorkflowSettings/Edit.tsx`
- Modify: `resources/js/Pages/AssetCategories/Index.tsx`

- [ ] **Step 1: Fix `Users/Edit.tsx`, `Users/Index.tsx`, `Users/Show.tsx`**
- `Users/Edit.tsx`: accept server-computed `roleLocked`, `canToggleStatus`, `canDelete`, `canEditEmail`, `allowedScopes`; remove hardcoded `user.role === 'kasubag'`, unused `units` prop, and wrong `'Kecamatan Sagulung'` fallback (use `'Semua Unit'` / `'—'`); disable email when `!canEditEmail`, disable active toggle when `!canToggleStatus`, gate Danger Zone on `canDelete`; render `errors.is_active`, `errors.unit_scope_override`, `errors.direct_permissions` / `direct_permissions.*`; compute section numbers dynamically; prune `direct_permissions` covered by newly chosen role.
- `Users/Index.tsx` & `Show.tsx`: gate per-row Edit/Toggle on `user.can_manage`; preserve `filters.per_page` in `applyFilter` & `handleResetFilters`; remove `- SIBIMA` from `<Head title>`; gate `pegawais.index`/`pegawais.show` links on `pegawai.view`.

- [ ] **Step 2: Fix `Roles/Index.tsx` & `RoleForm.tsx`**
- `Roles/Index.tsx`: gate Edit/Delete buttons on `role.can_manage`; remove unused `permissionGroups` prop.
- `RoleForm.tsx`: change slug sanitizer regex from `/[^a-z0-9_-]/g` to `/[^a-z0-9_]/g`; render `errors['permissions.*']`.

- [ ] **Step 3: Fix `Pegawai/Index.tsx`, `Create.tsx`, `PegawaiForm.tsx`, `Show.tsx`**
- `Pegawai/Index.tsx`: gate Edit button on `can.update`.
- `Pegawai/Create.tsx`: initialize `unit_id` from `defaultUnitId ?? auth.user?.unit?.id ?? units[0]?.id`.
- `PegawaiForm.tsx`: disable Unit Kerja select when `units.length <= 1`; dynamically append current `data.pangkat_golongan` to `pangkatItems` when not in `PANGKAT_OPTIONS`; add `image/webp` to `accept`.
- `Pegawai/Show.tsx`: display `pegawai.user?.roles?.[0]?.display_name` (fallback formatted slug) instead of hardcoded `ROLE_LABELS`; reflect real `pegawai.user?.is_active` badge; reset password fields & `clearErrors()` via `closeCreateAccountModal`.

- [ ] **Step 4: Fix `WorkflowSettings/Edit.tsx` & `AssetCategories/Index.tsx`**
- `WorkflowSettings/Edit.tsx`: assign stable `_uid` keys to steps (strip in `form.transform`), clear validation errors on reorder/remove, fallback `l.user ?? 'Sistem'`.
- `AssetCategories/Index.tsx`: clamp `safeCurrentPage = Math.min(currentPage, totalPages)`.

- [ ] **Step 5: Verify `npx tsc --noEmit` & commit**

```powershell
git add resources/js/Pages/Users/Edit.tsx resources/js/Pages/Users/Index.tsx resources/js/Pages/Users/Show.tsx resources/js/Pages/Roles/Index.tsx resources/js/Pages/Roles/Partials/RoleForm.tsx resources/js/Pages/Pegawai/Index.tsx resources/js/Pages/Pegawai/Create.tsx resources/js/Pages/Pegawai/Partials/PegawaiForm.tsx resources/js/Pages/Pegawai/Show.tsx resources/js/Pages/WorkflowSettings/Edit.tsx resources/js/Pages/AssetCategories/Index.tsx
git commit -m "fix(admin-ui): apply per-row RBAC gating, dynamic roleLocked, pegawai/role/workflow form fixes, and category page clamp (DDR-17)"
```

---

### Task 6: Profile, Import `usePoll`, Dashboard, LaporanMutasi, ActivityLogs, Navigasi, Auth Titles & ESLint Zero (`H14`, `M12`, `L1`, DDR-18)

**Files:**
- Modify: `resources/js/Pages/Profile/Edit.tsx`
- Modify: `resources/js/Pages/Profile/Partials/EditNameDialog.tsx`
- Modify: `resources/js/Pages/Profile/Partials/ActivityTab.tsx`
- Modify: `resources/js/Pages/Import/Index.tsx`
- Modify: `resources/js/Pages/Dashboard.tsx`
- Modify: `resources/js/Pages/LaporanMutasi/Index.tsx`
- Modify: `resources/js/Pages/ActivityLogs/Index.tsx`
- Modify: `resources/js/Pages/ActivityLogs/Partials/DiffInspectorModal.tsx`
- Modify: `resources/js/Layouts/AuthenticatedLayout.tsx`
- Modify: `resources/js/config/navigation.ts`
- Modify: `resources/js/types/index.d.ts`
- Modify: `resources/js/Pages/Auth/Login.tsx`
- Modify: `resources/js/Pages/Auth/ForgotPassword.tsx`
- Modify: `resources/js/Pages/Auth/ResetPassword.tsx`
- Modify: `resources/js/Pages/Auth/ConfirmPassword.tsx`
- Modify: `resources/js/Pages/Auth/VerifyEmail.tsx`

- [ ] **Step 1: Fix Profile (`Edit.tsx`, `EditNameDialog.tsx`, `ActivityTab.tsx`)**
- Lift `activityFilter` state to `Profile/Edit.tsx` (initialized from `aktivitasFilter ?? 'semua'`), pass down to `ActivityTab.tsx`, removing tab desync & ESLint disable comment.
- Render `form.errors.email` in `EditNameDialog.tsx`.

- [ ] **Step 2: Migrate `Import/Index.tsx` to Inertia v2 `usePoll` (DDR-18)**
- Replace `setInterval(() => router.reload(...), 2000)` with `<BatchPoller />` child component mounted when `active` that invokes `usePoll(2000, { only: ['batch', 'preview', 'riwayat'] })`.

- [ ] **Step 3: Fix `Dashboard.tsx`, `LaporanMutasi/Index.tsx`, `ActivityLogs/*`**
- `Dashboard.tsx`: display `auth.user?.role_label ?? formatRole(...)`; gate `"Persetujuan menunggu saya"` with `persetujuan.view && persetujuan.act` and `"Permohonan menunggu pemenuhan"` with `permohonan.fulfill`; link `"Mutasi pending"` to `/asset-mutations?status=pending`; gate `"Lihat Semua"` (`assets.index`) on `aset.view`.
- `LaporanMutasi/Index.tsx`: gate `masih_berjalan` links on `mutasi.view` and fallback `m.asal ?? '—'` / `m.tujuan ?? '—'`.
- `ActivityLogs/Index.tsx` & `DiffInspectorModal.tsx`: remove unused `FilterLines`, replace `Record<string, any>` with `Record<string, unknown>` (fixes 2 ESLint errors), remove broken `{ label: 'Pengaturan', href: '#' }` crumb & redundant outer padding, add `isDismissable` to `DiffInspectorModal`.

- [ ] **Step 4: Fix `AuthenticatedLayout.tsx`, `navigation.ts`, `types/index.d.ts`, & 5 Auth `<Head title>`**
- `AuthenticatedLayout.tsx`: replace `(r: any)` with `const userRoles = auth.user?.roles ?? []` (fixes ESLint error); compare `const path = url.split('?')[0]` in `isItemActive` (fixes Dashboard highlight with `?unit_id=`); render `auth.user?.role_label ?? formatRole(...)`.
- `navigation.ts`: add `'super-admin'` to `Role` union / `formatRole` (`replace(/[_-]+/g, ' ')`).
- `types/index.d.ts`: add `role_label?: string | null` to `AuthUser`, `'hilang'` to `PegawaiAsset['kondisi']`, `is_active?: boolean` to `Pegawai['user']`.
- Strip trailing ` - SIBIMA` from `<Head title>` in `Login.tsx`, `ForgotPassword.tsx`, `ResetPassword.tsx`, `ConfirmPassword.tsx`, `VerifyEmail.tsx`.

- [ ] **Step 5: Verify `npx tsc --noEmit` & ESLint (0 non-Prettier problems) & commit**

Run: `npx tsc --noEmit; npx eslint resources/js --rule 'prettier/prettier: off' --format compact`
Expected: Both exit code 0!

```powershell
git add resources/js/Pages/Profile/Edit.tsx resources/js/Pages/Profile/Partials/EditNameDialog.tsx resources/js/Pages/Profile/Partials/ActivityTab.tsx resources/js/Pages/Import/Index.tsx resources/js/Pages/Dashboard.tsx resources/js/Pages/LaporanMutasi/Index.tsx resources/js/Pages/ActivityLogs/Index.tsx resources/js/Pages/ActivityLogs/Partials/DiffInspectorModal.tsx resources/js/Layouts/AuthenticatedLayout.tsx resources/js/config/navigation.ts resources/js/types/index.d.ts resources/js/Pages/Auth/Login.tsx resources/js/Pages/Auth/ForgotPassword.tsx resources/js/Pages/Auth/ResetPassword.tsx resources/js/Pages/Auth/ConfirmPassword.tsx resources/js/Pages/Auth/VerifyEmail.tsx
git commit -m "fix(ui,eslint): lift Profile filter, use usePoll on Import, polish Dashboard/ActivityLogs/Auth titles, and reach 0 ESLint errors (DDR-18)"
```

---

### Task 7: Verifikasi Akhir Wave 3 (Pint, ESLint, Vite Build & Regresi Test)

- [ ] **Step 1: Format all modified PHP files on branch with Pint**

Run: `$files = git diff --name-only staging...HEAD -- '*.php'; if ($files) { & vendor/bin/pint @files --format agent }`
Expected: Exit code 0.

- [ ] **Step 2: Verify ESLint (non-Prettier) is 0 errors, 0 warnings**

Run: `npx eslint resources/js --rule 'prettier/prettier: off' --format compact`
Expected: Exit code 0, zero diagnostics.

- [ ] **Step 3: Verify TypeScript & Vite production build**

Run: `npm run build`
Expected: `tsc` exits 0 and `vite build` succeeds cleanly.

- [ ] **Step 4: Run Wave 3 regression test group**

Run:
```powershell
php artisan test tests/Feature/Wave3AuditTrailTest.php tests/Feature/Wave3BackendContractsTest.php tests/Feature/ActivityLogControllerTest.php tests/Feature/ActivityLogModelEventsTest.php tests/Feature/PermissionCatalogTest.php tests/Feature/PermissionSeederSafetyTest.php tests/Feature/PermissionCatalogSeederTest.php tests/Feature/WorkflowSettingsTest.php tests/Feature/UserControllerTest.php tests/Feature/RoleManagementBackendTest.php tests/Feature/RoleDelegationTest.php tests/Feature/PegawaiManagementTest.php tests/Feature/PegawaiAccessLinkTest.php tests/Feature/PegawaiCreateUserTest.php tests/Feature/AssetMutationIndexFilterTest.php tests/Feature/ApprovalActionControllerTest.php tests/Feature/ApprovalCancelTest.php tests/Feature/ApprovalReassignTest.php tests/Feature/ProfileTest.php tests/Feature/ProfileSessionTest.php tests/Feature/CreateSuperAdminCommandTest.php tests/Feature/UserLoginSecurityTest.php --compact
```
Expected: All tests PASS.

- [ ] **Step 5: Commit Pint diff (if any) & check clean `git status -sb`**
