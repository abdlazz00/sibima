# Desain Wave 1: Hardening Keamanan, RBAC, Mesin Workflow & Manajemen Akses

Status: Menunggu review.
Tanggal: 2026-12-06
Branch target: `staging`
DDR terkait: `docs/superpowers/decisions/2026-12-06-wave1-security-rbac-workflow-ddr.md`

Wave 1 menutup seluruh temuan Critical/High/Medium pada lapisan otorisasi, `AccessGuard`, mesin persetujuan (`ApprovalWorkflowService`), manajemen Pegawai/User/Role, keamanan sesi autentikasi, dan notifikasi.

---

## 1. Konteks & Cakupan

Audit codebase pada branch `staging` (`0cc40bd`) menemukan sejumlah celah keamanan, potensi crash HTTP 500, dan deadlock alur kerja di subsistem akses & workflow:

1. **Celah Policy (`C3`, `H2`, `H14`):** `PegawaiPolicy::view`, `AssetMutationPolicy::view`, dan `AssetRequestPolicy::view` tidak mensyaratkan permission `*.view`; `AssetMutationPolicy::view` dan `AssetRequestPolicy::view` tidak memanggil `ApprovalWorkflowService::canInspect()` sehingga approver hasil pengalihan lintas unit terkena 403; `AssetRequestPolicy::view` tidak mengecek `$user->unit_id !== null`; `AssetRequestController::index` menampilkan baris yang menghasilkan 403 saat dibuka; `PegawaiPolicy::createUser` tidak mengecek `canAccessUnit`; `AssetPolicy::create` & `AssetRequestPolicy::create` memblokir `super-admin` (`unit_id = null`).
2. **Lockout Admin Sistem (`C4`, `D1`, `M6`):** `AccessGuard` tidak mengecek `unit_scope === 'all'` / `accessibleUnitIds() === null`, sehingga satu-satunya `super-admin` dapat mengunci dirinya sendiri dengan mengubah scope ke `own`, dan user bercakupan sempit bisa terhitung sebagai pemegang. `AccessGuard::others` juga melakukan N+1 query, sementara `toggleStatus` dan `destroy` tidak mengecek `AccessGuard`.
3. **Integritas Hapus User & Custom Role (`C5`, `C6`):** `UserController::destroy` hanya mengecek `approvalActions()` dan crash 500 bila user punya relasi `RESTRICT` di 6 tabel lain atau membuat langkah workflow bertipe `user` deadlock lewat `nullOnDelete`. `RoleController::update`/`destroy` tidak memproteksi atau menyinkronkan `approver_role` di `workflow_steps`/`approval_request_steps`, menyebabkan `RoleDoesNotExist` (500) di `ApprovalWorkflowService::approversFor()`.
4. **Hardening Mesin Workflow & Pengaturan Alur (`H4`, `H5`, `M5`, DDR-03):** `canReassign()` tidak mengecek cakupan unit; user nonaktif (`is_active = false`) tidak disaring di `approversFor()`, `stepAllows()`, `reassign()`, `reassignCandidates()`, `WorkflowSettingsController::edit()`, dan `UpdateWorkflowRequest`; `reassignCandidates()` ikut menampilkan `created_by`; `UpdateWorkflowRequest` mengizinkan simpan langkah yang role/user-nya tidak punya `persetujuan.act`; `pendingFor()` N+1 untuk `AssetReport`/`AssetRequest`/`AssetMutation.unit` dan crash bila `approvable` orphan; `HandleInertiaRequests` menjalankan `pendingFor()` meski user tak berhak; `UnitScope::Subject` belum guard `$unit instanceof Unit`; `submit()`/`reset()` tidak menolak 0 langkah.
5. **Pegawai & Pembuatan Akun (`H1`, `H2`, `H3`, `H14`, `M5`, DDR-01):** `UpdateUserRequest` tidak mengecek `user.toggle-status` saat `is_active` berubah; `PegawaiService::FIELDS` membuang `unit_id` saat update dan `create()` mengabaikan scope `binaan`; `PegawaiRequest` tidak memvalidasi `canAccessUnit`; `CreatePegawaiUserRequest` tidak memakai `confirmed` dan salah memakai `canManageRole()` alih-alih `covers()`; `PegawaiService::createLoginForPegawai` mengisi `email_verified_at` padahal bukan `#[Fillable]`; payload `permissions: null` / `direct_permissions: null` memicu `TypeError` 500.
6. **Keamanan Sesi, Auth, Notifikasi & ActivityFeed (`C8`, `H14`, `M6`, DDR-02):** Ganti/reset password dan penonaktifan/reset password oleh admin tidak memutus sesi aktif lain maupun merotasi `remember_token`; `POST /reset-password` & `POST /confirm-password` tanpa throttle; `NewPasswordController` tidak mensyaratkan `is_active = true`; `ConfirmablePasswordController` tidak memvalidasi `string`; `LoginActivityRecorder` crash jika `email` berupa array; `Login.tsx` tidak menampilkan `flash.error` saat sesi diputus `EnsureUserIsActive`; `NotificationController::markRead` gagal membuka URL notifikasi terbaca; `ActivityFeed::paginate` tidak membatasi `$page` (DoS memori).

**Di luar cakupan Wave 1:** Perbaikan transaksi aset/penerimaan/mutasi/laporan/import (Wave 2), audit trail lengkap & polish kontrak UI/ESLint (Wave 3), migrasi Excel streaming (`D4–D6`), dan dukungan QR ID numerik lama (`D7`).

---

## 2. Arsitektur & Pendekatan

Perbaikan dilakukan langsung di batas tanggung jawab existing (`Policy`, `FormRequest`, `Service`, `Controller`, `Support`) tanpa membuat abstraksi baru yang spekulatif. Satu kelas utilitas kecil `App\Support\SessionInvalidator` ditambahkan agar mekanisme pemutusan sesi di tabel `sessions` + rotasi `remember_token` seragam di seluruh titik perubahan kredensial/status.

---

## 3. Desain Detail per Komponen

### 3.1 Policy & Cakupan Unit (`C3`, `H2`, `H14`)

| Policy / Method | Aturan Baru |
|---|---|
| `PegawaiPolicy::view(User $user, Pegawai $pegawai)` | `$user->can('pegawai.view') && $user->canAccessUnit($pegawai->unit)` |
| `PegawaiPolicy::createUser(User $user, Pegawai $pegawai)` | `$user->can('pegawai.create-user') && $user->canAccessUnit($pegawai->unit)` |
| `AssetMutationPolicy::view(User $user, AssetMutation $mutation)` | (`$user->can('mutasi.view')` dan unit asal/tujuan masuk `accessibleUnitIds()` atau `null`) **OR** (`$mutation->created_by === $user->id && $user->can('mutasi.create')`) **OR** `ApprovalWorkflowService::canInspect($user, $mutation->approvalRequest)` |
| `AssetRequestPolicy::view(User $user, AssetRequest $request)` | (`$user->can('permohonan.view') && $user->canAccessUnit($request->unit)`) **OR** (`$request->jenis === AssetRequestType::Unit && $user->can('permohonan.fulfill') && $user->unit_id !== null && $request->unit->parent_id === $user->unit_id`) **OR** (`$request->created_by === $user->id && $user->can('permohonan.create')`) **OR** `ApprovalWorkflowService::canInspect($user, $request->approvalRequest)` |
| `AssetPolicy::create(User $user)` | `$user->can('aset.create') && ($user->unit_id !== null \|\| $user->accessibleUnitIds() === null)` |
| `AssetRequestPolicy::create(User $user)` | `$user->can('permohonan.create') && ($user->unit_id !== null \|\| $user->accessibleUnitIds() === null)` |

Penyesuaian controller/service terkait:
- **`AssetRequestController::index()`**: `$canSeeBinaan` mensyaratkan `($user->unit?->isKecamatan() && $user->can('permohonan.fulfill')) || in_array($user->resolveUnitScope(), ['binaan', 'all'], true)` sehingga tidak ada baris di daftar yang 403 ketika dibuka.
- **`AssetController::create()` / `StoreAssetRequest` / `AssetService::create()` / `Assets/Create.tsx` & `AssetForm.tsx`**:
  - Mengikuti pola `PenerimaanAset`: `AssetController::create()` mengirim `units` (`$this->units->accessibleBy($request->user())`) dan `defaultUnitId` (`$request->user()->unit_id`).
  - `StoreAssetRequest::rules()` menambahkan `unit_id`: wajib jika `$this->user()?->unit_id === null`, opsional jika sudah punya `unit_id`, harus ada di `units` dan lolos `$this->user()->canAccessUnit($unit)`.
  - `AssetService::create()` memakai `$unitId = isset($data['unit_id']) ? (int) $data['unit_id'] : $actor->unit_id` (dan melempar `InvalidArgumentException` jika tetap `null`).
  - `Assets/Create.tsx` + `AssetForm.tsx` menampilkan dropdown `Unit Kerja` saat `units.length > 1 || defaultUnitId === null` (identik dengan `PenerimaanForm.tsx`).
- **`AssetRequestService::create()`**: ganti pengecekan `$actor->unit_id === null` menjadi `$actor->unit_id === null && $actor->accessibleUnitIds() !== null`. Untuk `Permohonan Pegawai`, `unit_id` sudah diambil dari `$pegawai->unit_id`; untuk `Permohonan Unit`, tetap dibatasi `$actor->unit?->isKelurahan()`.

### 3.2 `AccessGuard` & Pengamanan Administrasi Akses (`C4`, `D1`, `H1`, `H14`, `M6`, DDR-04)

- **`App\Support\AccessGuard`**:
  - `isHolder(User $user): bool`: mengembalikan `true` hanya bila `$user->is_active`, `$user->accessibleUnitIds() === null` (artinya punya role dan `resolveUnitScope() === 'all'`), dan memegang semua `self::REQUIRED` (`['pengaturan.role', 'user.manage-access']`).
  - `others(array $exceptIds): Collection`: memuat `User::where('is_active', true)->whereNotIn('id', $exceptIds)->with(['roles.permissions', 'permissions'])->get()->filter(fn (User $u) => self::isHolder($u))` (menghapus N+1 dari `D1`).
  - `survivesRoleEdit(Role $role, array $permissions, ?string $newUnitScope = null): bool`: mengevaluasi setiap user aktif (`with(['roles.permissions', 'permissions'])`) dengan:
    - mengganti permission `$role` dengan `$permissions`, dan
    - menghitung effective unit scope: `$user->unit_scope_override ?: ($firstRole->id === $role->id ? ($newUnitScope ?? $role->unit_scope) : ($firstRole->unit_scope ?? 'own'))`.
    - Mengembalikan `true` hanya jika minimal 1 user aktif memiliki effective scope `'all'` dan memenuhi seluruh `self::REQUIRED`.
- **`UpdateRoleRequest::after()`**:
  - Ambil `$effectivePermissions = $this->has('permissions') ? ($this->input('permissions') ?? []) : $role->permissions->pluck('name')->all()` dan `$newScope = (string) $this->input('unit_scope', $role->unit_scope)`.
  - Evaluasi `AccessGuard::survivesRoleEdit($role, $effectivePermissions, $newScope)` **selalu** (tidak hanya saat `$this->has('permissions')`), sehingga menurunkan `unit_scope` role pemegang terakhir ke `binaan`/`own` ikut ditolak. Error ditambahkan ke `unit_scope` bila penyebabnya scope, atau `permissions` bila penyebabnya izin.
  - Perbaiki `$this->input('permissions') ?? []` pada `StoreRoleRequest` dan `UpdateRoleRequest` agar `permissions: null` tidak memicu `TypeError`.
- **`UpdateUserRequest::after()` & `UserController::update()`**:
  - Tolak perubahan `is_active` (`$this->boolean('is_active') !== (bool) $target->is_active`) apabila `! $actor->can('user.toggle-status')` (error pada key `is_active`).
  - Gunakan `$this->input('direct_permissions') ?? []` di `UpdateUserRequest` dan `$request->validated('direct_permissions') ?? []` di `UserController::update()`.
  - Hitung `$effectiveScope = $request->validated('unit_scope_override') ?: $role->unit_scope` dan `$remainsAdmin = $request->boolean('is_active') && $effectiveScope === 'all' && array_diff(AccessGuard::REQUIRED, $allPerms) === []`.
  - Bungkus `UserController::update()` dalam `DB::transaction()` dengan `User::whereKey($user->id)->lockForUpdate()->firstOrFail()`, cek `AccessGuard` di dalam transaksi, lalu simpan data + `updateUserAccess()`. Bila `password` diubah atau `is_active` berubah menjadi `false`, panggil `SessionInvalidator::invalidateAll($user)` via `DB::afterCommit()`.
  - Jalankan pula pengecekan `AccessGuard` dalam transaksi + `lockForUpdate()` di `UserController::toggleStatus()` (ketika menonaktifkan, diikuti `SessionInvalidator::invalidateAll($user)`) dan `UserController::destroy()`.
  - Ganti import `Spatie\Permission\Models\Role` di `UserController` menjadi `App\Models\Role`.

### 3.3 Pegawai & Pembuatan Akun Login (`H2`, `H3`, `M5`, DDR-01)

- **`PegawaiRequest`**:
  - Tambahkan closure validasi pada `unit_id`: unit harus lolos `$this->user()->canAccessUnit($unit)`.
- **`PegawaiController`**:
  - `index()`, `create()`, `edit()`: kirim `units` yang disaring oleh `$user->accessibleUnitIds()` (bukan `Unit::all()`).
  - `show()`: saring `$assignableRoles` memakai `Role::with('permissions')->get()->filter(fn (Role $r) => $request->user()->covers($r->permissions->pluck('name')->all(), $r->unit_scope))`.
- **`CreatePegawaiUserRequest`**:
  - Ubah `'password'` menjadi `['required', 'string', 'min:8', 'confirmed']`.
  - Di `after()`, ganti `canManageRole($role)` dengan `$this->user()->covers($role->permissions->pluck('name')->all(), $role->unit_scope)` (dengan eager-load `with('permissions')`).
- **`PegawaiService` (DDR-01)**:
  - `create()`: gunakan `$data['unit_id']` (sudah divalidasi `canAccessUnit` di `PegawaiRequest`) bila tersedia, fallback ke `$actor->unit_id`.
  - `update()`: jalankan dalam `DB::transaction()`. Jika `isset($data['unit_id']) && (int) $data['unit_id'] !== (int) $pegawai->unit_id`:
    - Cek `$pegawai->assets()->exists()`; jika ada, lempar `ValidationException::withMessages(['unit_id' => 'Pegawai masih memegang aset. Lakukan pengembalian atau mutasi aset terlebih dahulu sebelum memindahkan unit.'])`.
    - Jika aman, simpan `unit_id` baru pada `$pegawai` **dan** sinkronkan `$pegawai->user?->update(['unit_id' => $newUnitId])`.
  - `createLoginForPegawai()`: setelah `User::create(...)`, panggil `$user->markEmailAsVerified()` (menggantikan `'email_verified_at' => now()` yang terbuang karena tidak di `#[Fillable]`).
  - `delete()`: hapus record DB dulu, baru hapus file foto & thumbnail via `DB::afterCommit()` atau setelah delete DB berhasil.

### 3.4 Proteksi Hapus User & Custom Role pada Workflow (`C5`, `C6`, DDR-05)

- **`UserController::destroy()` (DDR-05)**:
  - Sebelum menghapus, periksa semua ketergantungan audit & workflow:
    1. `$user->approvalActions()->exists()`
    2. `ApprovalRequest::where('created_by', $user->id)->exists()`
    3. `BeritaAcaraPenerimaan::where('created_by', $user->id)->exists()`
    4. `AssetMutation::where('created_by', $user->id)->exists()`
    5. `AssetReport::where('created_by', $user->id)->exists()`
    6. `AssetRequest::where('created_by', $user->id)->exists()`
    7. `WorkflowChangeLog::where('user_id', $user->id)->exists()`
    8. `WorkflowStep::where('approver_user_id', $user->id)->exists()`
    9. `ApprovalRequestStep::where('approver_user_id', $user->id)->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))->exists()`
  - Jika salah satu benar, kembalikan `back()->with('error', 'Akun ini masih terkait dengan riwayat dokumen, audit alur, atau langkah persetujuan dan tidak dapat dihapus. Silakan nonaktifkan akun ini sebagai gantinya.')`.
  - Setelah DB delete sukses, hapus `$user->foto_profile` **dan** panggil `app(ThumbnailService::class)->deleteThumbnails($user->foto_profile)`.
- **`RoleController::update()` & `destroy()` (`C6`)**:
  - `update()`: bungkus dalam `DB::transaction()`. Jika `! $role->is_system` dan `$newName !== $oldName`, perbarui `WorkflowStep::where('approver_role', $oldName)->update(['approver_role' => $newName])` dan `ApprovalRequestStep::where('approver_role', $oldName)->update(['approver_role' => $newName])`.
  - `destroy()`: tolak hapus bila `WorkflowStep::where('approver_role', $role->name)->exists()` atau `ApprovalRequestStep::where('approver_role', $role->name)->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))->exists()`.

### 3.5 Mesin Persetujuan, Pengaturan Alur & Notifikasi (`C6`, `C8`, `H4`, `H5`, `M5`, DDR-03)

- **`ApprovalWorkflowService`**:
  - `submit()`: tolak (`InvalidArgumentException`) jika `$definition->steps()->doesntExist()`.
  - `canAct(User $user, ApprovalRequest $request)`: kembalikan `false` jika `$request->approvable === null`.
  - `stepAllows(User $user, ApprovalRequestStep $step, Model $approvable)`: wajib `$user->is_active && $user->can('persetujuan.act')`.
  - `inUnitScope()`: pada `UnitScope::Subject`, cek `$approvable->unit instanceof Unit && $user->canAccessUnit($approvable->unit)`.
  - `canReassign(User $user, ApprovalRequest $request)`: wajib `$user->is_active && $user->can('persetujuan.reassign') && $request->status === ApprovalStatus::Pending && $this->inReassignScope($user, $request)`, dengan `inReassignScope()` memeriksa:
    - `$user->accessibleUnitIds() === null` → `true`;
    - `$approvable instanceof HasWorkflowUnits` → `$user->canAccessUnit($approvable->getOriginUnit()) || $user->canAccessUnit($approvable->getDestinationUnit())`;
    - `$approvable->unit instanceof Unit` → `$user->canAccessUnit($approvable->unit)`;
    - selainnya `false`.
  - `reassign()`: tolak jika `! $to->is_active`.
  - `reassignCandidates(?int $excludeUserId = null)`: query `User::where('is_active', true)->whereHas('roles')->with(['roles.permissions', 'permissions', 'unit'])`, kecualikan `$excludeUserId` bila diisi, saring `$u->can('persetujuan.act')`. Perbarui 4 controller `show()` (`PenerimaanAsetController`, `AssetMutationController`, `AssetReportController`, `AssetRequestController`) untuk mengirim `$approvalRequest->created_by`.
  - `approversFor()`: semua cabang (`User`, `AtasanUnit`, `Role`) memakai `where('is_active', true)` dan untuk `ApproverType::Role` memakai `User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', $step->approver_role))->with(['roles.permissions', 'permissions', 'unit'])->get()` (tidak melempar `RoleDoesNotExist`).
  - `pendingFor()`: tambahkan `AssetReport::class => ['unit']`, `AssetRequest::class => ['unit']`, dan `AssetMutation::class => ['unit', 'originUnit', 'destinationUnit']` ke `morphWith()`, serta filter `$r->approvable !== null && $this->canAct($user, $r)`.
- **`HandleInertiaRequests`**:
  - `pending_approvals`: kembalikan `0` langsung bila `! $request->user() || ! $request->user()->can('persetujuan.view') || ! $request->user()->can('persetujuan.act')`.
- **`WorkflowSettingsController::edit()`**:
  - `options.users`: tambah `->where('is_active', true)` dan eager-load `with(['roles.permissions', 'permissions', 'unit'])`.
- **`UpdateWorkflowRequest` (DDR-03)**:
  - `checkRoleStep()`: wajib ada minimal 1 user **aktif** pada role tsb yang memegang `persetujuan.act` (`User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', $role))->with(['roles.permissions', 'permissions'])->get()->contains(fn (User $u) => $u->can('persetujuan.act'))`).
  - `checkUserStep()`: wajib `$user = User::whereKey($id)->where('is_active', true)->has('roles')->with(['roles.permissions', 'permissions'])->first()` ada **dan** `$user->can('persetujuan.act')`.
- **`WorkflowSettingsService::reset()`**:
  - Tolak dengan `InvalidArgumentException` jika `WorkflowDefaults::steps($workflow->code)` kosong sebelum menghapus step lama.
- **`NotificationController::markRead()` (`C8`)**:
  - Query `$request->user()->notifications()->where('id', $notification)->first()`. Jika `$found && $found->read_at === null`, panggil `$found->markAsRead()`. Redirect ke `$found?->data['url']` jika ada, selainnya `back()`.

### 3.6 Keamanan Sesi, Auth & `ActivityFeed` (`H14`, `M6`, DDR-02)

- **Baru: `App\Support\SessionInvalidator`**:
  - `invalidateOthers(User $user, ?string $currentSessionId): void`: hapus `DB::table('sessions')->where('user_id', $user->id)->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))->delete()` + `$user->forceFill(['remember_token' => Str::random(60)])->saveQuietly()`.
  - `invalidateAll(User $user): void`: sama tanpa pengecualian `$currentSessionId`.
  - Dipakai oleh `PasswordController::update()` (`invalidateOthers`), `NewPasswordController::store()` (`invalidateAll`), `UserController::update()` (saat password diisi atau `is_active` berubah jadi `false` → `invalidateAll`), `UserController::toggleStatus()` (saat berubah jadi `false` → `invalidateAll`), dan `ProfileSessionController::destroyOthers()`.
- **`routes/auth.php`**: tambah `->middleware('throttle:6,1')` pada `POST /reset-password` dan `POST /confirm-password`.
- **`NewPasswordController::store()`**: kirim `'is_active' => true` di array kredensial `Password::reset(...)` agar akun nonaktif tidak bisa reset password dengan token lama.
- **`ConfirmablePasswordController::store()`**: validasi `$request->validate(['password' => ['required', 'string']])` sebelum `Auth::guard('web')->validate(...)`.
- **`LoginRequest`**: pertahankan pesan informatif akun dinonaktifkan (**DDR-02**).
- **`LoginActivityRecorder`**: cek `$raw = $request->input('email', ''); $input = is_string($raw) ? $raw : '';` sebelum `identifier()`.
- **`resources/js/Pages/Auth/Login.tsx`**: baca `usePage<PageProps>().props.flash` dan render `flash.error` dalam alert merah di atas form.
- **`ActivityFeed::paginate()`**: hitung `$total` terlebih dahulu, lalu clamp `$page = min($page, max(1, (int) ceil($total / self::PER_PAGE)))` sebelum menghitung `$limit = $page * self::PER_PAGE` (sekaligus cap absolut `$maxPage = 100`).

---

## 4. Strategi Pengujian (Pest TDD)

Semua perubahan diuji dengan Pest (`php artisan test <file> --compact`):
1. **Policy & Unit Scope (`C3`, `H2`, `H14`):** `tests/Feature/Policies/AssetMutationPolicyTest.php`, `tests/Feature/AssetRequestControllerTest.php`, `tests/Feature/PegawaiManagementTest.php`, `tests/Feature/AssetManageTest.php` — verifikasi 403 tanpa `*.view`, 200 untuk approver hasil reassign (`canInspect`), 403 `createUser` lintas unit, 200 create aset & permohonan pegawai oleh `super-admin` (`unit_id = null`).
2. **`AccessGuard` & Delegasi (`C4`, `H1`, `H3`, `H14`, `M6`):** `tests/Feature/AccessGuardTest.php`, `tests/Feature/UserControllerTest.php`, `tests/Feature/RoleManagementBackendTest.php`, `tests/Feature/PegawaiCreateUserTest.php`, `tests/Feature/PegawaiServiceTest.php` — uji anti-self-lockout scope `own`, bypass `user.toggle-status`, `permissions: null`, pindah unit pegawai dengan/tanpa aset + sinkron `user.unit_id`, `confirmed` & `email_verified_at` pada create user pegawai.
3. **Hapus User, Custom Role & Workflow (`C5`, `C6`, `C8`, `H4`, `H5`, `M5`, DDR-03):** `tests/Feature/WorkflowSettingsTest.php` (update kasus `verifikator` agar punya `persetujuan.act` + tambah kasus tolak tanpa `persetujuan.act` & user nonaktif), `tests/Feature/ApprovalReassignTest.php`, `tests/Feature/ApprovalPermissionTest.php`, `tests/Feature/NotificationInboxTest.php` — uji blokir hapus user berdokumen/step, cascade rename & blokir hapus custom role terpakai workflow, filter `is_active`, scope `canReassign`, dan buka notifikasi terbaca.
4. **Sesi, Auth & `ActivityFeed` (`H14`, `M6`):** `tests/Feature/Auth/PasswordUpdateTest.php`, `tests/Feature/Auth/PasswordResetTest.php`, `tests/Feature/Auth/PasswordConfirmationTest.php`, `tests/Feature/LoginLogTest.php`, `tests/Feature/ActivityFeedTest.php` — uji invalidasi sesi & rotasi `remember_token`, blokir reset akun nonaktif, throttle, array input `email[]`, dan clamp `?halaman=100000`.
5. **Validasi akhir Wave 1:** `vendor/bin/pint --dirty --format agent`, `npx tsc --noEmit`, dan `npm run build`.
