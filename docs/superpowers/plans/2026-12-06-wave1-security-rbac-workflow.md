# Wave 1: Hardening Keamanan, RBAC, Mesin Workflow & Manajemen Akses Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup seluruh temuan keamanan, otorisasi, lockout admin, crash FK/role, bug mesin persetujuan, dan invalidasi sesi pada Wave 1 di branch `staging`.

**Architecture:** Perbaikan dilakukan langsung pada batas layer existing (`Policy`, `FormRequest`, `Service`, `Controller`, `Support`) tanpa abstraksi spekulatif, ditambah satu helper kecil `App\Support\SessionInvalidator` untuk menyatukan pemutusan tabel `sessions` dan rotasi `remember_token` di seluruh titik perubahan kredensial/status.

**Tech Stack:** Laravel 13, PHP 8.5, Spatie Permission v8.3, Inertia.js v2 + React 19 + TypeScript 5, Pest v5.2, Laravel Pint.

**Spec:** [docs/superpowers/specs/2026-12-06-wave1-security-rbac-workflow-design.md](file:///C:/Users/abdulaziz/Documents/pribadi/SIBIMA/docs/superpowers/specs/2026-12-06-wave1-security-rbac-workflow-design.md)
**DDR:** [docs/superpowers/decisions/2026-12-06-wave1-security-rbac-workflow-ddr.md](file:///C:/Users/abdulaziz/Documents/pribadi/SIBIMA/docs/superpowers/decisions/2026-12-06-wave1-security-rbac-workflow-ddr.md)

## Global Constraints

- Bekerja di branch `staging`; jangan ubah atau hapus folder untracked `scripts/manual-book/`.
- Tidak boleh ada nama role bawaan tertanam di aturan bisnis (Dynamic RBAC, DDR-04).
- Seluruh kontrol struktur PHP wajib memakai kurung kurawal `{ }`, explicit parameter & return types, serta diformat dengan `vendor/bin/pint --dirty --format agent`.
- **DDR-01:** Edit `pegawais.unit_id` wajib memblokir jika pegawai masih memegang aset (`$pegawai->assets()->exists()`) dan menyinkronkan `users.unit_id` dalam transaksi bila aman.
- **DDR-02:** Pertahankan pesan login informatif untuk akun nonaktif di `LoginRequest` (jangan pecahkan `UserLoginSecurityTest`).
- **DDR-03:** `UpdateWorkflowRequest` menolak keras langkah alur jika role tidak memiliki user aktif berizin `persetujuan.act` atau user target tidak aktif / tidak berizin `persetujuan.act`.
- **DDR-04:** `AccessGuard` mensyaratkan user aktif, `accessibleUnitIds() === null` (punya role + effective `unit_scope === 'all'`), dan memegang `pengaturan.role` + `user.manage-access`.
- **DDR-05:** Hapus User diblokir bila memiliki relasi pada 9 tabel audit/workflow; custom role diblokir hapus & di-cascade rename pada `workflow_steps`/`approval_request_steps`.
- **DDR-06:** Pemutusan sesi dan rotasi `remember_token` disentralisasi di `App\Support\SessionInvalidator`.
- Di Windows PowerShell 5.1, jangan gunakan operator `&&` saat menjalankan command.

---

### Task 1: Hardening Policy `view()` & `create()`, `AssetRequestController::index` & Super Admin Asset/Request Create

**Files:**
- Modify: `app/Policies/PegawaiPolicy.php:15-38`
- Modify: `app/Policies/AssetMutationPolicy.php:16-26`
- Modify: `app/Policies/AssetRequestPolicy.php:17-31`
- Modify: `app/Policies/AssetPolicy.php:20-23`
- Modify: `app/Http/Controllers/AssetRequestController.php:44-48`
- Modify: `app/Services/AssetRequestService.php:34-36`
- Modify: `app/Http/Controllers/AssetController.php:67-76`
- Modify: `app/Http/Requests/StoreAssetRequest.php:20-27`
- Modify: `app/Services/AssetService.php:36-46`
- Modify: `resources/js/Pages/Assets/Create.tsx:8-56`
- Modify: `resources/js/Pages/Assets/Partials/AssetForm.tsx:10-35, 50-60, 102-120`
- Test: `tests/Feature/Wave1PolicyAccessTest.php`

**Interfaces:**
- Consumes: `ApprovalWorkflowService::canInspect(User $user, ?ApprovalRequest $request): bool`, `UnitRepositoryInterface::accessibleBy(User $user): Collection`
- Produces: Policy `view()` berbasis permission + cakupan unit + `canInspect`, serta `AssetController::create()` mengirim prop `units` dan `defaultUnitId` ke `Assets/Create.tsx`.

- [ ] **Step 1: Write failing feature tests for Policy bypasses, `canInspect()`, index/show parity & super-admin create**

Create `tests/Feature/Wave1PolicyAccessTest.php`:

```php
<?php

use App\Enums\AssetRequestType;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use App\Models\Role;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\WorkflowDefinitionSeeder;

beforeEach(function () {
    (new WorkflowDefinitionSeeder)->run();

    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan A');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan B');
    $this->superAdmin = userWithRole('super-admin');
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->adminKelA = userWithRole('admin_kelurahan', $this->kelA);
    $this->lurahB = userWithRole('lurah', $this->kelB);
    $this->category = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
});

it('forbids viewing pegawai, mutation, and asset request without view permission even within same unit', function () {
    $viewer = userWithRole('viewer_only', $this->kelA);
    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kelA->id]);

    $mutation = AssetMutation::create([
        'nomor_mutasi' => 'MUT/W1/001',
        'jenis_mutasi' => 'internal',
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-10-10',
        'status' => 'pending',
        'created_by' => $this->adminKelA->id,
    ]);

    $assetRequest = AssetRequest::create([
        'nomor_permohonan' => 'PM/2026/9001',
        'jenis' => AssetRequestType::Pegawai,
        'pegawai_id' => $pegawai->id,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->category->id,
        'jumlah' => 1,
        'keterangan' => 'Uji akses',
        'status' => 'pending',
        'created_by' => $this->adminKelA->id,
    ]);

    expect($viewer->can('view', $pegawai))->toBeFalse()
        ->and($viewer->can('view', $mutation))->toBeFalse()
        ->and($viewer->can('view', $assetRequest))->toBeFalse();
});

it('forbids pegawai createUser outside actor unit scope', function () {
    $kelAdmin = userWithRole('admin_kelurahan', $this->kelA);
    $kelAdmin->givePermissionTo('pegawai.create-user');
    $pegawaiB = Pegawai::factory()->create(['unit_id' => $this->kelB->id]);

    expect($kelAdmin->can('createUser', $pegawaiB))->toBeFalse();
});

it('allows reassigned cross-unit approver to view mutation and asset request via canInspect', function () {
    $workflow = app(ApprovalWorkflowService::class);
    $kasubag = userWithRole('kasubag');
    $pegawaiA = Pegawai::factory()->create(['unit_id' => $this->kelA->id]);

    $mutation = AssetMutation::create([
        'nomor_mutasi' => 'MUT/W1/002',
        'jenis_mutasi' => 'internal',
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-10-10',
        'status' => 'pending',
        'created_by' => $this->adminKelA->id,
    ]);
    $mutApproval = $workflow->submit($mutation, 'mutasi_internal_kel', $this->adminKelA);
    $workflow->reassign($mutApproval, $kasubag, $this->lurahB, 'Alihkan sementara');

    $assetRequest = AssetRequest::create([
        'nomor_permohonan' => 'PM/2026/9002',
        'jenis' => AssetRequestType::Pegawai,
        'pegawai_id' => $pegawaiA->id,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->category->id,
        'jumlah' => 1,
        'keterangan' => 'Uji reassign',
        'status' => 'pending',
        'created_by' => $this->adminKelA->id,
    ]);
    $reqApproval = $workflow->submit($assetRequest, 'permohonan_pegawai', $this->adminKelA);
    $workflow->reassign($reqApproval, $kasubag, $this->lurahB, 'Alihkan sementara');

    $this->actingAs($this->lurahB)->get(route('asset-mutations.show', $mutation))->assertOk();
    $this->actingAs($this->lurahB)->get(route('asset-requests.show', $assetRequest))->assertOk();
});

it('hides child kelurahan unit requests on index from kecamatan user without permohonan.fulfill', function () {
    Role::findByName('admin_kecamatan')->revokePermissionTo('permohonan.fulfill');
    $adminKec = $this->adminKec->fresh();

    AssetRequest::create([
        'nomor_permohonan' => 'PM/2026/9003',
        'jenis' => AssetRequestType::Unit,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->category->id,
        'jumlah' => 2,
        'keterangan' => 'Permohonan unit kelurahan',
        'status' => 'pending',
        'created_by' => $this->adminKelA->id,
    ]);

    $this->actingAs($adminKec)
        ->get(route('asset-requests.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('items.data', 0));
});

it('allows unitless super-admin to create asset with explicit unit_id and create pegawai asset request', function () {
    $this->actingAs($this->superAdmin)->get(route('assets.create'))->assertOk();

    $this->actingAs($this->superAdmin)
        ->post(route('assets.store'), [
            'unit_id' => $this->kelA->id,
            'category_id' => $this->category->id,
            'kode_barang' => '1.3.2.05.01.001',
            'nama_aset' => 'Meja Super Admin',
            'kondisi' => 'baik',
            'tanggal_perolehan' => '2026-01-15',
            'nilai_perolehan' => 1500000,
            'nilai_buku' => 1500000,
        ])
        ->assertRedirect();

    expect(Asset::where('nama_aset', 'Meja Super Admin')->firstOrFail()->unit_id)->toBe($this->kelA->id);

    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kelA->id]);

    $this->actingAs($this->superAdmin)
        ->post(route('asset-requests.store'), [
            'jenis' => 'pegawai',
            'pegawai_id' => $pegawai->id,
            'category_id' => $this->category->id,
            'keterangan' => 'Dibuat oleh super admin',
        ])
        ->assertRedirect();

    expect(AssetRequest::where('pegawai_id', $pegawai->id)->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Wave1PolicyAccessTest.php --compact`
Expected: FAIL on all 5 assertions (policy bypasses, missing `canInspect`, index leak, 403 for unitless `super-admin`).

- [ ] **Step 3: Implement policy, controller, request, service & Asset Create UI changes**

Update `app/Policies/PegawaiPolicy.php`:
```php
    public function view(User $user, Pegawai $pegawai): bool
    {
        return $user->can('pegawai.view') && $user->canAccessUnit($pegawai->unit);
    }
```
and
```php
    public function createUser(User $user, Pegawai $pegawai): bool
    {
        return $user->can('pegawai.create-user') && $user->canAccessUnit($pegawai->unit);
    }
```

Update `app/Policies/AssetMutationPolicy.php`:
```php
use App\Services\ApprovalWorkflowService;
```
```php
    public function view(User $user, AssetMutation $mutation): bool
    {
        $accessibleUnitIds = $user->accessibleUnitIds();
        $inScope = $accessibleUnitIds === null
            || in_array($mutation->origin_unit_id, $accessibleUnitIds, true)
            || in_array($mutation->destination_unit_id, $accessibleUnitIds, true);

        if ($user->can('mutasi.view') && $inScope) {
            return true;
        }

        if ($mutation->created_by === $user->id && $user->can('mutasi.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $mutation->approvalRequest);
    }
```

Update `app/Policies/AssetRequestPolicy.php`:
```php
use App\Services\ApprovalWorkflowService;
```
```php
    public function view(User $user, AssetRequest $request): bool
    {
        if ($user->can('permohonan.view') && $user->canAccessUnit($request->unit)) {
            return true;
        }

        if ($request->jenis === AssetRequestType::Unit
            && $user->can('permohonan.fulfill')
            && $user->unit_id !== null
            && $request->unit->parent_id === $user->unit_id) {
            return true;
        }

        if ($request->created_by === $user->id && $user->can('permohonan.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $request->approvalRequest);
    }

    public function create(User $user): bool
    {
        return $user->can('permohonan.create')
            && ($user->unit_id !== null || $user->accessibleUnitIds() === null);
    }
```

Update `app/Http/Controllers/AssetRequestController.php:44`:
```php
        $canSeeBinaan = ($user->unit?->isKecamatan() && $user->can('permohonan.fulfill'))
            || in_array($user->resolveUnitScope(), ['binaan', 'all'], true);
```

Update `app/Services/AssetRequestService.php:34`:
```php
            if (! $actor->can('permohonan.create') || ($actor->unit_id === null && $actor->accessibleUnitIds() !== null)) {
                throw new InvalidArgumentException('Hanya pengguna berwenang yang dapat membuat permohonan.');
            }
```

Update `app/Policies/AssetPolicy.php:20-23`:
```php
    public function create(User $user): bool
    {
        return $user->can('aset.create')
            && ($user->unit_id !== null || $user->accessibleUnitIds() === null);
    }
```

Update `app/Http/Controllers/AssetController.php:67-76`:
```php
    public function create(Request $request): Response
    {
        Gate::authorize('create', Asset::class);

        return Inertia::render('Assets/Create', [
            'categories' => $this->categories->tree(),
            'units' => $this->units->accessibleBy($request->user()),
            'defaultUnitId' => $request->user()->unit_id,
            'kondisiOptions' => Kondisi::options(),
            'maxPhotos' => StoreAssetRequest::MAX_PHOTOS,
        ]);
    }
```

Update `app/Http/Requests/StoreAssetRequest.php` — add `use App\Models\Unit;` and in `rules()`:
```php
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'unit_id' => [
                $this->user()?->unit_id === null ? 'required' : 'nullable',
                'integer',
                Rule::exists('units', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $unit = Unit::find($value);

                    if ($unit !== null && ! $this->user()->canAccessUnit($unit)) {
                        $fail('Anda tidak memiliki akses untuk unit kerja tersebut.');
                    }
                },
            ],
            ...$this->descriptiveRules(),
            'kondisi' => ['required', Rule::enum(Kondisi::class)],
            ...$this->photoRules(),
        ];
    }
```
and add message `'unit_id.required' => 'Unit kerja wajib dipilih.',` to `messages()`.

Update `app/Services/AssetService.php:38-45`:
```php
        return DB::transaction(function () use ($data, $photos, $actor) {
            $unitId = isset($data['unit_id']) && $data['unit_id'] !== ''
                ? (int) $data['unit_id']
                : $actor->unit_id;

            if ($unitId === null) {
                throw new \InvalidArgumentException('Unit kerja aset wajib ditentukan.');
            }

            $asset = $this->assets->create([
                ...Arr::only($data, self::DESCRIPTIVE_FIELDS),
                'kondisi' => $data['kondisi'],
                'unit_id' => $unitId,
                'status' => AssetStatus::Aktif,
                'nomor_register' => $this->assets->maxRegisterNumber($data['kode_barang']) + 1,
            ]);
```

Update `resources/js/Pages/Assets/Create.tsx`:
```tsx
interface CreateProps extends PageProps {
    categories: AssetCategory[];
    units: { id: number; name: string; type: string }[];
    defaultUnitId: number | null;
    kondisiOptions: { value: string; label: string }[];
    maxPhotos: number;
}

export default function Create({ categories, units, defaultUnitId, kondisiOptions, maxPhotos }: CreateProps) {
    const form = useForm<AssetFormData>({
        unit_id: defaultUnitId ? String(defaultUnitId) : '',
        category_id: '',
        kode_barang: '',
        nama_aset: '',
        merk_type: '',
        kondisi: 'baik',
        tanggal_perolehan: '',
        sumber_perolehan: '',
        nilai_perolehan: '',
        nilai_buku: '',
        no_dokumen: '',
        keterangan: '',
        photos: [],
    });
```
Pass `units={units}` and `defaultUnitId={defaultUnitId}` to `<AssetForm />`.

Update `resources/js/Pages/Assets/Partials/AssetForm.tsx`:
- Add `unit_id?: string;` to `AssetFormData`.
- Add `units?: { id: number; name: string; type: string }[];` and `defaultUnitId?: number | null;` to `Props`.
- Render inside "Informasi Dasar Aset" right before Subkategori Aset:
```tsx
{units && (units.length > 1 || defaultUnitId === null) && (
    <Select
        label="Unit Kerja"
        isRequired
        placeholder="Pilih unit kerja..."
        items={units.map((u) => ({ id: String(u.id), label: u.name }))}
        selectedKey={data.unit_id || null}
        onSelectionChange={(key) => setData('unit_id', key == null ? '' : String(key))}
        isInvalid={Boolean(errors.unit_id)}
        hint={errors.unit_id}
    >
        {(item) => <Select.Item id={item.id} label={item.label} />}
    </Select>
)}
```

- [ ] **Step 4: Run targeted tests**

Run: `php artisan test tests/Feature/Wave1PolicyAccessTest.php tests/Feature/Policies/AssetMutationPolicyTest.php tests/Feature/AssetManageTest.php tests/Feature/AssetRequestControllerTest.php tests/Feature/PolicyDynamicPermissionTest.php tests/Feature/PolicyRevocationTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Policies/PegawaiPolicy.php app/Policies/AssetMutationPolicy.php app/Policies/AssetRequestPolicy.php app/Policies/AssetPolicy.php app/Http/Controllers/AssetRequestController.php app/Services/AssetRequestService.php app/Http/Controllers/AssetController.php app/Http/Requests/StoreAssetRequest.php app/Services/AssetService.php resources/js/Pages/Assets/Create.tsx resources/js/Pages/Assets/Partials/AssetForm.tsx tests/Feature/Wave1PolicyAccessTest.php
git commit -m "fix(rbac): enforce view permissions, canInspect, and unitless super-admin create"
```

---

### Task 2: `AccessGuard` Global Scope Invariant (DDR-04), Eager-Load (`D1`), `user.toggle-status` Guard & Null-Safe Requests

**Files:**
- Modify: `app/Support/AccessGuard.php:10-52`
- Modify: `app/Http/Requests/StoreRoleRequest.php:38`
- Modify: `app/Http/Requests/UpdateRoleRequest.php:39-56`
- Modify: `app/Http/Requests/UpdateUserRequest.php:33-65`
- Modify: `app/Http/Controllers/UserController.php:19, 197-273`
- Test: `tests/Feature/AccessGuardTest.php`
- Test: `tests/Feature/UserAccessGuardWave1Test.php`

**Interfaces:**
- Produces:
  - `AccessGuard::isHolder(User $user): bool` (requires `is_active === true`, `accessibleUnitIds() === null`, and `REQUIRED` permissions)
  - `AccessGuard::others(array $exceptIds): Collection` (eager-loads `roles.permissions` & `permissions`)
  - `AccessGuard::survivesRoleEdit(Role $role, array $permissions, ?string $newUnitScope = null): bool`

- [ ] **Step 1: Write failing tests for self-lockout scope change, `toggle-status` bypass, and `permissions: null`**

Add tests in `tests/Feature/UserAccessGuardWave1Test.php`:

```php
<?php

use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->superAdmin = userWithRole('super-admin');
});

it('prevents sole global admin from narrowing their own role unit_scope to own', function () {
    $role = Role::findByName('super-admin');

    $this->actingAs($this->superAdmin)
        ->put(route('roles.update', $role), [
            'display_name' => 'Super Admin',
            'unit_scope' => 'own',
        ])
        ->assertSessionHasErrors('unit_scope');

    expect($role->fresh()->unit_scope)->toBe('all');
});

it('prevents sole global admin from setting unit_scope_override to own on self', function () {
    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $this->superAdmin), [
            'email' => $this->superAdmin->email,
            'is_active' => true,
            'role' => 'super-admin',
            'unit_scope_override' => 'own',
        ])
        ->assertSessionHas('error');

    expect($this->superAdmin->fresh()->unit_scope_override)->toBeNull();
});

it('does not count a unit-scoped user with direct access permissions as a global AccessGuard holder', function () {
    $localAdmin = userWithRole('admin_kecamatan', $this->kec);
    $localAdmin->givePermissionTo(['pengaturan.role', 'user.manage-access']);

    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $this->superAdmin), [
            'email' => $this->superAdmin->email,
            'is_active' => true,
            'role' => 'admin_kecamatan',
        ])
        ->assertSessionHas('error');

    expect($this->superAdmin->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('blocks changing is_active via users.update without user.toggle-status permission', function () {
    $managerRole = Role::create(['name' => 'user_mgr', 'display_name' => 'User Mgr', 'unit_scope' => 'own', 'is_system' => false]);
    $managerRole->givePermissionTo(['user.view', 'user.manage-access', 'aset.view']);
    $manager = User::factory()->create(['unit_id' => $this->kec->id])->assignRole($managerRole);

    $targetRole = Role::create(['name' => 'viewer_unit', 'display_name' => 'Viewer', 'unit_scope' => 'own', 'is_system' => false]);
    $targetRole->givePermissionTo(['aset.view']);
    $target = User::factory()->create(['unit_id' => $this->kec->id, 'is_active' => true])->assignRole($targetRole);

    $this->actingAs($manager)
        ->put(route('users.update', $target), [
            'email' => $target->email,
            'is_active' => false,
            'role' => 'viewer_unit',
        ])
        ->assertSessionHasErrors('is_active');

    expect($target->fresh()->is_active)->toBeTrue();
});

it('handles explicit null permissions and direct_permissions without TypeError', function () {
    $this->actingAs($this->superAdmin)
        ->post(route('roles.store'), [
            'name' => 'role_kosong',
            'display_name' => 'Role Kosong',
            'unit_scope' => 'own',
            'permissions' => null,
        ])
        ->assertRedirect(route('roles.index'));

    $role = Role::where('name', 'role_kosong')->firstOrFail();

    $this->actingAs($this->superAdmin)
        ->put(route('roles.update', $role), [
            'name' => 'role_kosong',
            'display_name' => 'Role Kosong 2',
            'unit_scope' => 'own',
            'permissions' => null,
        ])
        ->assertRedirect(route('roles.index'));

    $target = userWithRole('admin_kecamatan', $this->kec);

    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $target), [
            'email' => $target->email,
            'is_active' => true,
            'role' => 'admin_kecamatan',
            'direct_permissions' => null,
        ])
        ->assertRedirect(route('users.show', $target));
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/UserAccessGuardWave1Test.php --compact`
Expected: FAIL (scope lockout allowed, toggle-status bypassed, `TypeError` on `null`).

- [ ] **Step 3: Implement `AccessGuard`, FormRequests & `UserController` guards**

Update `app/Support/AccessGuard.php`:
```php
<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/** Menjaga agar selalu ada pengguna aktif bercakupan global yang dapat mengelola role dan akses pengguna. */
final class AccessGuard
{
    public const REQUIRED = ['pengaturan.role', 'user.manage-access'];

    public const MESSAGE = 'Perubahan ini akan membuat tidak ada lagi pengguna aktif bercakupan penuh yang dapat mengelola role dan akses pengguna.';

    public static function isHolder(User $user): bool
    {
        if (! $user->is_active || $user->accessibleUnitIds() !== null) {
            return false;
        }

        return collect(self::REQUIRED)->every(fn (string $permission) => $user->can($permission));
    }

    /**
     * Pengguna aktif selain $exceptIds yang memegang semua izin pengelola dan cakupan penuh.
     *
     * @param  list<int>  $exceptIds
     * @return Collection<int, User>
     */
    public static function others(array $exceptIds): Collection
    {
        return User::where('is_active', true)
            ->whereNotIn('id', $exceptIds)
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->filter(fn (User $user) => self::isHolder($user));
    }

    /**
     * Apakah masih ada pemegang global bila izin dan/atau cakupan unit $role diganti.
     *
     * @param  list<string>  $permissions
     */
    public static function survivesRoleEdit(Role $role, array $permissions, ?string $newUnitScope = null): bool
    {
        $targetScope = $newUnitScope ?? $role->unit_scope;

        return User::where('is_active', true)
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->contains(function (User $user) use ($role, $permissions, $targetScope): bool {
                $firstRole = $user->roles->first();

                if ($firstRole === null) {
                    return false;
                }

                $effectiveScope = $user->unit_scope_override
                    ?: ($firstRole->id === $role->id ? $targetScope : ($firstRole->unit_scope ?? 'own'));

                if ($effectiveScope !== 'all') {
                    return false;
                }

                $granted = $user->permissions->pluck('name');

                foreach ($user->roles as $assigned) {
                    $granted = $granted->merge(
                        $assigned->id === $role->id ? $permissions : $assigned->permissions->pluck('name')
                    );
                }

                return array_diff(self::REQUIRED, $granted->all()) === [];
            });
    }
}
```

Update `app/Http/Requests/StoreRoleRequest.php:38`:
```php
            if (! $actor->covers($this->input('permissions') ?? [])) {
```

Update `app/Http/Requests/UpdateRoleRequest.php:39-55`:
```php
        return [function (Validator $validator) {
            $role = $this->route('role');

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $incomingPermissions = $this->has('permissions')
                ? ($this->input('permissions') ?? [])
                : $role->permissions->pluck('name')->all();
            $incomingScope = (string) $this->input('unit_scope', $role->unit_scope);

            if (! $this->user()->covers($incomingPermissions, $incomingScope)) {
                $validator->errors()->add('permissions', 'Izin atau cakupan unit melebihi milik Anda.');
            }

            if (AccessGuard::others([])->isNotEmpty()
                && ! AccessGuard::survivesRoleEdit($role, $incomingPermissions, $incomingScope)) {
                $errorKey = ! AccessGuard::survivesRoleEdit($role, $incomingPermissions, $role->unit_scope)
                    ? 'permissions'
                    : 'unit_scope';
                $validator->errors()->add($errorKey, AccessGuard::MESSAGE);
            }
        }];
```

Update `app/Http/Requests/UpdateUserRequest.php:33-64`:
- Add `is_active` guard in first closure:
```php
            if ($this->boolean('is_active') !== (bool) $target->is_active && ! $actor->can('user.toggle-status')) {
                $validator->errors()->add('is_active', 'Anda tidak berwenang mengubah status aktif pengguna.');
            }
```
- Change line 57 to:
```php
            if (! $actor->covers($this->input('direct_permissions') ?? [])) {
```

Update `app/Http/Controllers/UserController.php`:
- Replace `use Spatie\Permission\Models\Role;` with `use App\Models\Role;`.
- Wrap `update()` in `DB::transaction()` locking `$user` via `User::whereKey($user->id)->lockForUpdate()->firstOrFail()`, evaluate `$effectiveScope = $request->validated('unit_scope_override') ?: $role->unit_scope`, set `$remainsAdmin = $request->boolean('is_active') && $effectiveScope === 'all' && array_diff(AccessGuard::REQUIRED, array_merge($role->permissions->pluck('name')->all(), $request->validated('direct_permissions') ?? [])) === [];`, and pass `$request->validated('direct_permissions') ?? []` to `updateUserAccess()`.
- Wrap `toggleStatus()` in `DB::transaction()` with `lockForUpdate()`; when deactivating (`$locked->is_active === true`), block if `AccessGuard::isHolder($locked) && AccessGuard::others([$locked->id])->isEmpty()`.
- In `destroy()`, check `AccessGuard::isHolder($locked) && AccessGuard::others([$locked->id])->isEmpty()` inside the locked transaction as well.

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/UserAccessGuardWave1Test.php tests/Feature/AccessGuardTest.php tests/Feature/UserControllerTest.php tests/Feature/RoleDelegationTest.php tests/Feature/RoleManagementBackendTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Support/AccessGuard.php app/Http/Requests/StoreRoleRequest.php app/Http/Requests/UpdateRoleRequest.php app/Http/Requests/UpdateUserRequest.php app/Http/Controllers/UserController.php tests/Feature/UserAccessGuardWave1Test.php
git commit -m "fix(rbac): require global scope in AccessGuard and guard toggle-status & null permissions"
```

---

### Task 3: Pegawai Unit Transfer (DDR-01), Scoped Units, `covers()` Role Assignment & Create-User Fixes

**Files:**
- Modify: `app/Http/Requests/PegawaiRequest.php:20-36`
- Modify: `app/Http/Controllers/PegawaiController.php:1-102`
- Modify: `app/Http/Requests/CreatePegawaiUserRequest.php:17-37`
- Modify: `app/Services/PegawaiService.php:17-75`
- Test: `tests/Feature/PegawaiServiceTest.php`
- Test: `tests/Feature/PegawaiCreateUserTest.php`

**Interfaces:**
- Consumes: `UnitRepositoryInterface::accessibleBy(User $user): Collection`, `User::covers(array $permissions, string $scope = 'own'): bool`
- Produces: `PegawaiService::update()` enforces DDR-01 (blocks unit move when holding assets, syncs `user.unit_id` in transaction when 0 assets held); `CreatePegawaiUserRequest` enforces `confirmed` and `covers()`.

- [ ] **Step 1: Update & add failing tests in `PegawaiServiceTest.php` and `PegawaiCreateUserTest.php`**

In `tests/Feature/PegawaiServiceTest.php`, replace `it('never moves unit_id on update', ...)` with DDR-01 tests + `binaan` scope test:

```php
it('lets a binaan-scoped actor create a pegawai in a child kelurahan', function () {
    $camat = userWithRole('camat', $this->kec);

    $pegawai = $this->service->create(($this->data)(['unit_id' => $this->kel->id]), null, $camat);

    expect($pegawai->unit_id)->toBe($this->kel->id);
});

it('updates unit_id and syncs linked user unit_id when pegawai holds no assets', function () {
    $kasubag = userWithRole('kasubag');
    $pegawai = $this->service->create(($this->data)(['unit_id' => $this->kel->id]), null, $kasubag);
    $user = $this->service->createLoginForPegawai($pegawai, 'pindah@simaset.test', 'password123', 'admin_kelurahan');

    $this->service->update($pegawai->fresh(), ($this->data)(['unit_id' => $this->kec->id, 'nama' => 'Ahmad F.']), null);

    expect($pegawai->refresh()->unit_id)->toBe($this->kec->id)
        ->and($pegawai->nama)->toBe('Ahmad F.')
        ->and($user->refresh()->unit_id)->toBe($this->kec->id);
});

it('blocks moving pegawai unit_id when pegawai still holds an asset', function () {
    $kasubag = userWithRole('kasubag');
    $pegawai = $this->service->create(($this->data)(['unit_id' => $this->kel->id]), null, $kasubag);
    \App\Models\Asset::factory()->create(['unit_id' => $this->kel->id, 'current_holder_id' => $pegawai->id]);

    expect(fn () => $this->service->update($pegawai->fresh(), ($this->data)(['unit_id' => $this->kec->id]), null))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($pegawai->refresh()->unit_id)->toBe($this->kel->id);
});
```

In `tests/Feature/PegawaiCreateUserTest.php`, add `'password_confirmation' => 'password123'` to the existing valid POST payloads, assert `$user->email_verified_at !== null`, and append:

```php
it('rejects mismatched password_confirmation when creating pegawai login', function () {
    $this->actingAs(userWithRole('kasubag'))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'mismatch@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'different123',
            'role' => 'admin_kelurahan',
        ])
        ->assertSessionHasErrors('password');

    expect(User::where('email', 'mismatch@simaset.test')->exists())->toBeFalse();
});

it('lets a unit-scoped user with pegawai.create-user assign a covered role even when held in another unit', function () {
    $kec = \App\Models\Unit::findOrFail($this->kel->parent_id);
    $kelB = makeKelurahan($kec, 'Kelurahan Lain');
    userWithRole('admin_kelurahan', $kelB);

    $kelAdmin = userWithRole('admin_kelurahan', $this->kel);
    $kelAdmin->givePermissionTo('pegawai.create-user');

    $this->actingAs($kelAdmin)
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'unitscoped@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin_kelurahan',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $created = User::where('email', 'unitscoped@simaset.test')->firstOrFail();
    expect($created->email_verified_at)->not->toBeNull();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PegawaiServiceTest.php tests/Feature/PegawaiCreateUserTest.php --compact`
Expected: FAIL on DDR-01 unit move/block, `binaan` create, `confirmed` rule, `email_verified_at`, and unit-scoped role assignment.

- [ ] **Step 3: Implement `PegawaiRequest`, `PegawaiController`, `CreatePegawaiUserRequest`, `PegawaiService`**

Update `app/Http/Requests/PegawaiRequest.php:31` (import `App\Models\Unit`):
```php
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $unit = Unit::find($value);

                    if ($unit !== null && ! $this->user()->canAccessUnit($unit)) {
                        $fail('Anda tidak memiliki akses untuk unit kerja tersebut.');
                    }
                },
            ],
```

Update `app/Http/Controllers/PegawaiController.php`:
- Inject `private readonly UnitRepositoryInterface $units` in `__construct`.
- Replace `Unit::orderBy('name')->get(['id', 'name', 'type'])` in `index`, `create`, `edit` with `$this->units->accessibleBy($request->user())`.
- In `show()`, change `$assignableRoles` to:
```php
        $assignableRoles = Role::with('permissions')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $r) => $request->user()->covers($r->permissions->pluck('name')->all(), $r->unit_scope))
            ->map(fn (Role $r) => ['value' => $r->name, 'label' => $r->display_name ?? $r->name])
            ->values();
```

Update `app/Http/Requests/CreatePegawaiUserRequest.php`:
```php
            'password' => ['required', 'string', 'min:8', 'confirmed'],
```
and in `after()`:
```php
            $role = Role::with('permissions')->where('name', $this->input('role'))->first();
            if ($role && ! $this->user()->covers($role->permissions->pluck('name')->all(), $role->unit_scope)) {
                $validator->errors()->add('role', 'Anda tidak memiliki wewenang untuk memberikan role ini.');
            }
```

Update `app/Services/PegawaiService.php`:
- Import `App\Models\Unit`.
- In `create()`:
```php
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
```
- In `update()`:
```php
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
```
- In `delete()`:
```php
    public function delete(Pegawai $pegawai): void
    {
        $foto = $pegawai->foto_profile;

        $this->pegawais->delete($pegawai);

        if ($foto) {
            app(ThumbnailService::class)->deleteThumbnails($foto);
            Storage::disk('public')->delete($foto);
        }
    }
```
- In `createLoginForPegawai()`: remove `'email_verified_at' => now(),` from `User::create([...])` and call `$user->markEmailAsVerified();` right after `User::create(...)`.

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/PegawaiServiceTest.php tests/Feature/PegawaiCreateUserTest.php tests/Feature/PegawaiManagementTest.php tests/Feature/PegawaiAccessLinkTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Requests/PegawaiRequest.php app/Http/Controllers/PegawaiController.php app/Http/Requests/CreatePegawaiUserRequest.php app/Services/PegawaiService.php tests/Feature/PegawaiServiceTest.php tests/Feature/PegawaiCreateUserTest.php
git commit -m "fix(pegawai): implement unit transfer rule (DDR-01), password confirm, and scoped role assignment"
```

---

### Task 4: Proteksi Hapus User (DDR-05) & Proteksi/Cascade Custom Role pada Workflow

**Files:**
- Modify: `app/Http/Controllers/UserController.php:249-273`
- Modify: `app/Http/Controllers/RoleController.php:68-106`
- Test: `tests/Feature/Wave1UserAndRoleIntegrityTest.php`

**Interfaces:**
- Consumes: `ThumbnailService::deleteThumbnails(string $path): void`
- Produces: Safe delete guards returning flash `error` instead of SQLSTATE 23000 500 or workflow deadlock; transactional cascade-update of `approver_role` on custom role rename.

- [ ] **Step 1: Write failing tests for user delete guards, thumbnail cleanup & custom role workflow rename/delete**

Create `tests/Feature/Wave1UserAndRoleIntegrityTest.php`:

```php
<?php

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\UnitScope;
use App\Models\ApprovalRequestStep;
use App\Models\AssetCategory;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStep;
use App\Services\ApprovalWorkflowService;
use App\Services\ThumbnailService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->superAdmin = userWithRole('super-admin');
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
});

it('refuses to delete a user who created a Berita Acara instead of throwing 500', function () {
    BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/DEL/001',
        'tanggal_penerimaan' => '2026-10-01',
        'no_kontrak_spk' => 'SPK/1',
        'unit_id' => $this->kec->id,
        'created_by' => $this->adminKec->id,
        'status' => 'draft',
    ]);

    $this->actingAs($this->superAdmin)
        ->delete(route('users.destroy', $this->adminKec))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(User::whereKey($this->adminKec->id)->exists())->toBeTrue();
});

it('refuses to delete a user assigned to a workflow step', function () {
    $wf = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();
    $wf->steps()->first()->update([
        'approver_type' => ApproverType::User,
        'approver_role' => null,
        'approver_user_id' => $this->adminKec->id,
        'unit_scope' => UnitScope::None,
    ]);

    $this->actingAs($this->superAdmin)
        ->delete(route('users.destroy', $this->adminKec))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(User::whereKey($this->adminKec->id)->exists())->toBeTrue();
});

it('deletes user profile photo thumbnail when deleting an unreferenced user', function () {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('avatar.jpg', 200, 200)->store('profile-photos', 'public');
    app(ThumbnailService::class)->generate($path);
    $this->adminKec->update(['foto_profile' => $path]);

    $this->actingAs($this->superAdmin)
        ->delete(route('users.destroy', $this->adminKec))
        ->assertRedirect(route('users.index'));

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertMissing('thumbs/96x96/'.pathinfo($path, PATHINFO_DIRNAME).'/'.pathinfo($path, PATHINFO_FILENAME).'.webp');
});

it('cascades custom role rename to workflow_steps and approval_request_steps', function () {
    $custom = Role::create(['name' => 'verifikator_lama', 'display_name' => 'Verifikator', 'unit_scope' => 'all', 'is_system' => false]);
    $custom->givePermissionTo('persetujuan.act');
    $holder = User::factory()->create(['unit_id' => $this->kec->id])->assignRole($custom);

    $wf = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();
    $wf->steps()->first()->update(['approver_type' => ApproverType::Role, 'approver_role' => 'verifikator_lama', 'unit_scope' => UnitScope::None]);

    $cat = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/REN/001', 'tanggal_penerimaan' => '2026-10-01', 'no_kontrak_spk' => 'SPK/2',
        'unit_id' => $this->kec->id, 'created_by' => $this->adminKec->id, 'status' => 'submitted',
    ]);
    $ba->items()->create(['nama_aset' => 'Kursi', 'category_id' => $cat->id, 'jumlah_unit' => 1, 'nilai_per_unit' => 100000, 'kondisi_awal' => 'baik']);
    $req = app(ApprovalWorkflowService::class)->submit($ba, 'penerimaan_aset', $this->adminKec);

    $this->actingAs($this->superAdmin)
        ->put(route('roles.update', $custom), [
            'name' => 'verifikator_baru',
            'display_name' => 'Verifikator Baru',
            'unit_scope' => 'all',
            'permissions' => ['persetujuan.act'],
        ])
        ->assertRedirect(route('roles.index'));

    expect(WorkflowStep::where('approver_role', 'verifikator_baru')->exists())->toBeTrue()
        ->and(ApprovalRequestStep::where('approval_request_id', $req->id)->where('approver_role', 'verifikator_baru')->exists())->toBeTrue()
        ->and(app(ApprovalWorkflowService::class)->canAct($holder->fresh(), $req->fresh()))->toBeTrue();
});

it('refuses to delete a custom role still referenced by workflow_steps', function () {
    $custom = Role::create(['name' => 'verifikator_terpakai', 'display_name' => 'Verifikator', 'unit_scope' => 'all', 'is_system' => false]);
    $wf = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();
    $wf->steps()->first()->update(['approver_type' => ApproverType::Role, 'approver_role' => 'verifikator_terpakai', 'unit_scope' => UnitScope::None]);

    $this->actingAs($this->superAdmin)
        ->delete(route('roles.destroy', $custom))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(Role::where('name', 'verifikator_terpakai')->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Wave1UserAndRoleIntegrityTest.php --compact`
Expected: FAIL (500 FK crash on user delete, workflow deadlock, thumbnail leak, un-cascaded rename, deleted role).

- [ ] **Step 3: Implement UserController & RoleController integrity guards**

In `app/Http/Controllers/UserController.php`:
- Import `ApprovalStatus`, `ApprovalRequest`, `ApprovalRequestStep`, `AssetMutation`, `AssetReport`, `AssetRequest`, `BeritaAcaraPenerimaan`, `WorkflowChangeLog`, `WorkflowStep`, `ThumbnailService`.
- Add private helper `hasAuditOrWorkflowReferences(User $user): bool`:
```php
    private function hasAuditOrWorkflowReferences(User $user): bool
    {
        return $user->approvalActions()->exists()
            || ApprovalRequest::where('created_by', $user->id)->exists()
            || BeritaAcaraPenerimaan::where('created_by', $user->id)->exists()
            || AssetMutation::where('created_by', $user->id)->exists()
            || AssetReport::where('created_by', $user->id)->exists()
            || AssetRequest::where('created_by', $user->id)->exists()
            || WorkflowChangeLog::where('user_id', $user->id)->exists()
            || WorkflowStep::where('approver_user_id', $user->id)->exists()
            || ApprovalRequestStep::where('approver_user_id', $user->id)
                ->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))
                ->exists();
    }
```
- Use `hasAuditOrWorkflowReferences($user)` in `destroy()`, and after transaction completes delete both `$user->foto_profile` and `app(ThumbnailService::class)->deleteThumbnails($user->foto_profile)`.

In `app/Http/Controllers/RoleController.php`:
- Import `ApprovalStatus`, `ApprovalRequestStep`, `WorkflowStep`, `DB`.
- In `update()`, wrap in `DB::transaction()`:
```php
        DB::transaction(function () use ($request, $role): void {
            $oldName = $role->name;
            $data = [
                'display_name' => $request->validated('display_name'),
                'unit_scope' => $request->validated('unit_scope'),
                'unit_head_of' => $request->validated('unit_head_of'),
                'description' => $request->validated('description'),
            ];

            if (! $role->is_system && $request->filled('name')) {
                $data['name'] = $request->validated('name');
            }

            $role->update($data);

            if (isset($data['name']) && $data['name'] !== $oldName) {
                WorkflowStep::where('approver_role', $oldName)->update(['approver_role' => $data['name']]);
                ApprovalRequestStep::where('approver_role', $oldName)->update(['approver_role' => $data['name']]);
            }

            if ($request->has('permissions')) {
                $role->syncPermissions($request->validated('permissions') ?? []);
            }
        });
```
- In `destroy()`, add check before `$role->delete()`:
```php
        $usedInWorkflow = WorkflowStep::where('approver_role', $role->name)->exists()
            || ApprovalRequestStep::where('approver_role', $role->name)
                ->whereHas('request', fn ($q) => $q->where('status', ApprovalStatus::Pending))
                ->exists();

        if ($usedInWorkflow) {
            return back()->with('error', 'Role ini masih digunakan pada alur persetujuan dan tidak dapat dihapus.');
        }
```

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/Wave1UserAndRoleIntegrityTest.php tests/Feature/UserControllerTest.php tests/Feature/RoleManagementBackendTest.php tests/Feature/RoleSystemGuardTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers/UserController.php app/Http/Controllers/RoleController.php tests/Feature/Wave1UserAndRoleIntegrityTest.php
git commit -m "fix(admin): guard user/role deletion against audit & workflow integrity errors (DDR-05)"
```

---

### Task 5: Hardening Mesin Persetujuan, Pengaturan Alur (DDR-03) & `HandleInertiaRequests`

**Files:**
- Modify: `app/Services/ApprovalWorkflowService.php:27-57, 171-358`
- Modify: `app/Http/Controllers/PenerimaanAsetController.php:177-179`
- Modify: `app/Http/Controllers/AssetMutationController.php:126`
- Modify: `app/Http/Controllers/AssetReportController.php:129`
- Modify: `app/Http/Controllers/AssetRequestController.php:128`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php:56-58`
- Modify: `app/Http/Controllers/WorkflowSettingsController.php:83-86`
- Modify: `app/Http/Requests/UpdateWorkflowRequest.php:67-100`
- Modify: `app/Services/WorkflowSettingsService.php:30-39`
- Test: `tests/Feature/WorkflowSettingsTest.php:183-199`
- Test: `tests/Feature/Wave1WorkflowHardeningTest.php`

**Interfaces:**
- Produces: `ApprovalWorkflowService::reassignCandidates(?int $excludeUserId = null): array`, strict DDR-03 validation in `UpdateWorkflowRequest`, unit-scoped `canReassign()`, `is_active = true` enforcement across approval engine & workflow settings.

- [ ] **Step 1: Write failing tests & update `WorkflowSettingsTest.php` for DDR-03**

In `tests/Feature/WorkflowSettingsTest.php:183-199`, grant `$verifikator->givePermissionTo('persetujuan.act');` so the existing custom-role happy-path test aligns with DDR-03.

Create `tests/Feature/Wave1WorkflowHardeningTest.php`:

```php
<?php

use App\Enums\ApproverType;
use App\Enums\UnitScope;
use App\Models\AssetCategory;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\WorkflowDefinitionSeeder;

beforeEach(function () {
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan A');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan B');
    $this->superAdmin = userWithRole('super-admin');
    $this->kasubag = userWithRole('kasubag');
    $this->adminKelA = userWithRole('admin_kelurahan', $this->kelA);
    $this->lurahA = userWithRole('lurah', $this->kelA);
    $this->lurahB = userWithRole('lurah', $this->kelB);
    $this->engine = app(ApprovalWorkflowService::class);
});

it('rejects saving workflow steps whose role or user lacks persetujuan.act or is inactive (DDR-03)', function () {
    $wf = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();

    $noActRole = Role::create(['name' => 'peninjau_pasif', 'display_name' => 'Peninjau', 'unit_scope' => 'all', 'is_system' => false]);
    User::factory()->create(['unit_id' => $this->kec->id, 'is_active' => true])->assignRole($noActRole);

    $this->actingAs($this->superAdmin)->put(route('workflow-settings.update', $wf), [
        'steps' => [[
            'label' => 'Tinjau', 'approver_type' => 'role', 'approver_role' => 'peninjau_pasif',
            'approver_user_id' => null, 'unit_scope' => 'none',
        ]],
    ])->assertSessionHasErrors('steps.0.approver_role');

    $inactiveApprover = userWithRole('camat', $this->kec);
    $inactiveApprover->update(['is_active' => false]);

    $this->actingAs($this->superAdmin)->put(route('workflow-settings.update', $wf), [
        'steps' => [[
            'label' => 'User Nonaktif', 'approver_type' => 'user', 'approver_role' => null,
            'approver_user_id' => $inactiveApprover->id, 'unit_scope' => 'none',
        ]],
    ])->assertSessionHasErrors('steps.0.approver_user_id');
});

it('blocks inactive users from acting, receiving notifications, or being reassigned', function () {
    $cat = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/INACT/001', 'tanggal_penerimaan' => '2026-10-01', 'no_kontrak_spk' => 'SPK/3',
        'unit_id' => $this->kec->id, 'created_by' => $this->adminKelA->id, 'status' => 'submitted',
    ]);
    $ba->items()->create(['nama_aset' => 'Meja', 'category_id' => $cat->id, 'jumlah_unit' => 1, 'nilai_per_unit' => 100000, 'kondisi_awal' => 'baik']);

    $this->kasubag->update(['is_active' => false]);
    $req = $this->engine->submit($ba, 'penerimaan_aset', $this->adminKelA);

    expect($this->kasubag->notifications()->count())->toBe(0)
        ->and($this->engine->canAct($this->kasubag->fresh(), $req))->toBeFalse();

    $activeKasubag = userWithRole('kasubag');
    $candidateIds = collect($this->engine->reassignCandidates($req->created_by))->pluck('id');
    expect($candidateIds)->not->toContain($this->kasubag->id)->not->toContain($this->adminKelA->id);

    expect(fn () => $this->engine->reassign($req, $activeKasubag, $this->kasubag->fresh(), 'tes'))
        ->toThrow(InvalidArgumentException::class);
});

it('restricts canReassign to approvables within actor unit scope', function () {
    $this->lurahB->givePermissionTo('persetujuan.reassign');
    $cat = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/SCOPE/001', 'tanggal_penerimaan' => '2026-10-01', 'no_kontrak_spk' => 'SPK/4',
        'unit_id' => $this->kelA->id, 'created_by' => $this->adminKelA->id, 'status' => 'submitted',
    ]);
    $ba->items()->create(['nama_aset' => 'Kursi', 'category_id' => $cat->id, 'jumlah_unit' => 1, 'nilai_per_unit' => 100000, 'kondisi_awal' => 'baik']);
    $req = $this->engine->submit($ba, 'penerimaan_aset', $this->adminKelA);

    expect($this->engine->canReassign($this->lurahB->fresh(), $req))->toBeFalse()
        ->and($this->engine->canReassign($this->kasubag, $req))->toBeTrue();
});

it('degrades safely instead of throwing RoleDoesNotExist when an approver role is missing', function () {
    $wf = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();
    $wf->steps()->first()->update(['approver_type' => ApproverType::Role, 'approver_role' => 'role_hilang', 'unit_scope' => UnitScope::None]);

    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/MISS/001', 'tanggal_penerimaan' => '2026-10-01', 'no_kontrak_spk' => 'SPK/5',
        'unit_id' => $this->kec->id, 'created_by' => $this->adminKelA->id, 'status' => 'submitted',
    ]);

    $req = $this->engine->submit($ba, 'penerimaan_aset', $this->adminKelA);
    expect($req->status->value)->toBe('pending');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/Wave1WorkflowHardeningTest.php --compact`
Expected: FAIL on DDR-03 rejection, inactive approver/reassign, cross-unit `canReassign`, and `RoleDoesNotExist`.

- [ ] **Step 3: Implement Workflow Engine, Settings & Inertia middleware updates**

Update `app/Services/ApprovalWorkflowService.php`:
- Import `App\Models\AssetReport`, `App\Models\AssetRequest`.
- In `submit()`: verify `$definition->steps()->exists()`, throwing `InvalidArgumentException("Alur persetujuan '{$workflowCode}' tidak memiliki langkah.")` if empty.
- In `canAct()`: return `false` when `$request->approvable === null`.
- In `canReassign()`:
```php
    public function canReassign(User $user, ApprovalRequest $request): bool
    {
        return $user->is_active
            && $user->can('persetujuan.reassign')
            && $request->status === ApprovalStatus::Pending
            && $this->inReassignScope($user, $request);
    }

    private function inReassignScope(User $user, ApprovalRequest $request): bool
    {
        if ($user->accessibleUnitIds() === null) {
            return true;
        }

        $approvable = $request->approvable;

        if ($approvable === null) {
            return false;
        }

        if ($approvable instanceof HasWorkflowUnits) {
            return $user->canAccessUnit($approvable->getOriginUnit())
                || $user->canAccessUnit($approvable->getDestinationUnit());
        }

        $unit = $approvable->unit ?? null;

        return $unit instanceof Unit && $user->canAccessUnit($unit);
    }
```
- In `reassign()`: add guard right after `canReassign`:
```php
        if (! $to->is_active) {
            throw new InvalidArgumentException('Approver tujuan tidak aktif.');
        }
```
- In `reassignCandidates(?int $excludeUserId = null)`:
```php
    public function reassignCandidates(?int $excludeUserId = null): array
    {
        return User::where('is_active', true)
            ->whereHas('roles')
            ->when($excludeUserId !== null, fn ($q) => $q->whereKeyNot($excludeUserId))
            ->with(['roles.permissions', 'permissions', 'unit'])
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('persetujuan.act'))
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->getRoleNames()->first(),
                'unit' => $u->unit?->name,
            ])->values()->all();
    }
```
- Pass `$approvalRequest->created_by` in `PenerimaanAsetController::show()`, `AssetMutationController::show()`, `AssetReportController::show()`, and `AssetRequestController::show()`.
- In `pendingFor()`:
```php
                'approvable' => fn (MorphTo $morph) => $morph->morphWith([
                    BeritaAcaraPenerimaan::class => ['unit'],
                    AssetMutation::class => ['unit', 'originUnit', 'destinationUnit'],
                    AssetReport::class => ['unit'],
                    AssetRequest::class => ['unit'],
                ]),
```
  and filter `fn (ApprovalRequest $r) => $r->approvable !== null && $this->canAct($user, $r)`.
- In `approversFor()`:
```php
    private function approversFor(ApprovalRequestStep $step, Model $approvable): Collection
    {
        $base = User::where('is_active', true)->with(['roles.permissions', 'permissions', 'unit']);

        $candidates = match ($step->approver_type) {
            ApproverType::User => $step->approver_user_id !== null ? $base->whereKey($step->approver_user_id)->get() : new Collection,
            ApproverType::AtasanUnit => $base->whereHas('roles', fn ($q) => $q->where('unit_head_of', $this->unitKind($approvable)))->get(),
            ApproverType::Role => $step->approver_role !== null ? $base->whereHas('roles', fn ($q) => $q->where('name', $step->approver_role))->get() : new Collection,
        };

        return $candidates->filter(fn (User $u) => $this->stepAllows($u, $step, $approvable))->values();
    }
```
- In `stepAllows()`: require `$user->is_active && $user->can('persetujuan.act') && match (...)`.
- In `inUnitScope()`: for `UnitScope::Subject`, return `($approvable->unit ?? null) instanceof Unit && $user->canAccessUnit($approvable->unit)`.

Update `app/Http/Middleware/HandleInertiaRequests.php:56-58`:
```php
            'pending_approvals' => fn () => ($request->user()
                && $request->user()->can('persetujuan.view')
                && $request->user()->can('persetujuan.act'))
                ? app(ApprovalWorkflowService::class)->pendingFor($request->user())->count()
                : 0,
```

Update `app/Http/Controllers/WorkflowSettingsController.php:83-86`:
```php
                'users' => User::where('is_active', true)
                    ->whereHas('roles')
                    ->with(['roles.permissions', 'permissions', 'unit'])
                    ->orderBy('name')
                    ->get()
                    ->map(fn (User $u) => [
                        'id' => $u->id, 'name' => $u->name, 'role' => $u->getRoleNames()->first(), 'unit' => $u->unit?->name,
                        'can_act' => $u->can('persetujuan.act'),
                    ])->values(),
```

Update `app/Http/Requests/UpdateWorkflowRequest.php:67-100` (DDR-03):
```php
    private function checkRoleStep(Validator $validator, int $i, array $step, string $capability): void
    {
        $role = $step['approver_role'] ?? null;

        if (! is_string($role) || ! Role::where('name', $role)->exists()) {
            $validator->errors()->add("steps.$i.approver_role", 'Pilih role approver yang valid.');

            return;
        }

        $hasActiveApprover = User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', $role))
            ->with(['roles.permissions', 'permissions'])
            ->get()
            ->contains(fn (User $u) => $u->can('persetujuan.act'));

        if (! $hasActiveApprover) {
            $validator->errors()->add("steps.$i.approver_role", "Belum ada user aktif dengan role {$role} yang memiliki izin Setujui / Tolak.");
        }

        $scope = $step['unit_scope'] ?? 'none';
        $allowed = match ($capability) {
            'subject' => ['none', 'subject'],
            'origin_destination' => ['none', 'origin', 'destination'],
            default => ['none'],
        };

        if (! in_array($scope, $allowed, true)) {
            $validator->errors()->add("steps.$i.unit_scope", 'Cakupan unit ini tidak tersedia untuk alur tersebut.');
        }
    }

    private function checkUserStep(Validator $validator, int $i, array $step): void
    {
        $id = $step['approver_user_id'] ?? null;
        $user = $id !== null
            ? User::whereKey($id)->where('is_active', true)->has('roles')->with(['roles.permissions', 'permissions'])->first()
            : null;

        if ($user === null || ! $user->can('persetujuan.act')) {
            $validator->errors()->add("steps.$i.approver_user_id", 'Pilih user aktif yang memiliki role valid dan izin Setujui / Tolak.');
        }
    }
```

Update `app/Services/WorkflowSettingsService.php:30-39`:
```php
    public function reset(WorkflowDefinition $workflow, User $by): void
    {
        if (WorkflowDefaults::steps($workflow->code) === []) {
            throw new \InvalidArgumentException("Pengaturan default untuk alur \"{$workflow->code}\" tidak ditemukan.");
        }

        DB::transaction(function () use ($workflow, $by) {
            $before = $this->snapshot($workflow);

            WorkflowDefaults::applyTo($workflow);

            $this->log($workflow, $by, 'reset', $before);
        });
    }
```

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/Wave1WorkflowHardeningTest.php tests/Feature/WorkflowSettingsTest.php tests/Feature/ApprovalPermissionTest.php tests/Feature/ApprovalReassignTest.php tests/Feature/ApprovalWorkflowServiceTest.php tests/Feature/PersetujuanControllerTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Services/ApprovalWorkflowService.php app/Http/Controllers/PenerimaanAsetController.php app/Http/Controllers/AssetMutationController.php app/Http/Controllers/AssetReportController.php app/Http/Controllers/AssetRequestController.php app/Http/Middleware/HandleInertiaRequests.php app/Http/Controllers/WorkflowSettingsController.php app/Http/Requests/UpdateWorkflowRequest.php app/Services/WorkflowSettingsService.php tests/Feature/WorkflowSettingsTest.php tests/Feature/Wave1WorkflowHardeningTest.php
git commit -m "fix(workflow): harden active/permission validation (DDR-03), reassign scope, and pendingFor eager-loading"
```

---

### Task 6: Notifikasi Terbaca (`C8`) & Batas Halaman `ActivityFeed` (`M6`)

**Files:**
- Modify: `app/Http/Controllers/NotificationController.php:35-43`
- Modify: `app/Services/ActivityFeed.php:18-43`
- Test: `tests/Feature/NotificationInboxTest.php`
- Test: `tests/Feature/ActivityFeedTest.php`

**Interfaces:**
- Produces: `NotificationController::markRead()` redirects to `data['url']` even for already-read notifications; `ActivityFeed::paginate()` clamps `$page` to `min(100, max(1, ceil($total / PER_PAGE)))` before querying.

- [ ] **Step 1: Add failing tests in `NotificationInboxTest.php` and `ActivityFeedTest.php`**

In `tests/Feature/NotificationInboxTest.php`, add:
```php
it('still redirects to the target url when opening an already-read notification', function () {
    $user = userWithRole('kasubag');
    $user->notifications()->create([
        'id' => \Illuminate\Support\Str::uuid()->toString(),
        'type' => \App\Notifications\ApprovalStepNotification::class,
        'data' => ['message' => 'Sudah dibaca', 'url' => '/penerimaan-aset/1'],
        'read_at' => now(),
    ]);
    $notification = $user->notifications()->firstOrFail();

    $this->actingAs($user)
        ->post(route('notifications.read', $notification->id))
        ->assertRedirect('/penerimaan-aset/1');
});
```

In `tests/Feature/ActivityFeedTest.php`, add:
```php
it('clamps excessive page numbers instead of querying unbounded limits', function () {
    $user = userWithRole('kasubag');
    \App\Models\LoginLog::create([
        'user_id' => $user->id,
        'identifier' => $user->email,
        'event' => 'login',
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome Windows',
    ]);

    $result = app(\App\Services\ActivityFeed::class)->paginate($user, 'semua', 100000);

    expect($result->currentPage())->toBe(1)
        ->and($result->total())->toBe(1)
        ->and($result->items())->toHaveCount(1);
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/NotificationInboxTest.php tests/Feature/ActivityFeedTest.php --compact`
Expected: FAIL on already-read redirect (redirects back instead of `/penerimaan-aset/1`) and `currentPage()` returning `100000` with 0 items.

- [ ] **Step 3: Implement `NotificationController::markRead` & `ActivityFeed::paginate`**

Update `app/Http/Controllers/NotificationController.php:35-43`:
```php
    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $found = $request->user()->notifications()->where('id', $notification)->first();

        if ($found !== null && $found->read_at === null) {
            $found->markAsRead();
        }

        $url = $found?->data['url'] ?? null;

        return $url ? redirect($url) : back();
    }
```

Update `app/Services/ActivityFeed.php:16-43`:
```php
    public const PER_PAGE = 15;

    private const MAX_PAGE = 100;

    public function paginate(User $user, string $filter, int $page): LengthAwarePaginator
    {
        $total = 0;

        if ($filter !== 'login') {
            $total += ApprovalRequest::where('created_by', $user->id)->whereHasMorph('approvable', '*')->count();
            $total += ApprovalAction::where('user_id', $user->id)->whereHas('request', fn ($q) => $q->whereHasMorph('approvable', '*'))->count();
        }

        if ($filter !== 'pekerjaan') {
            $total += LoginLog::where('user_id', $user->id)->count();
        }

        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PER_PAGE)));
        $page = min(max(1, $page), $lastPage);
        $limit = $page * self::PER_PAGE;
        $entries = collect();

        if ($filter !== 'login') {
            $entries = $entries->merge($this->requestEntries($user, $limit))->merge($this->actionEntries($user, $limit));
        }

        if ($filter !== 'pekerjaan') {
            $entries = $entries->merge($this->loginEntries($user, $limit));
        }

        $items = $entries
            ->sortByDesc(fn (array $e) => $e['waktu'])
            ->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)
            ->values()
            ->all();

        return new LengthAwarePaginator($items, $total, self::PER_PAGE, $page);
    }
```

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/NotificationInboxTest.php tests/Feature/ActivityFeedTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Http/Controllers/NotificationController.php app/Services/ActivityFeed.php tests/Feature/NotificationInboxTest.php tests/Feature/ActivityFeedTest.php
git commit -m "fix(notifications,profile): open already-read notifications and bound ActivityFeed pagination"
```

---

### Task 7: `SessionInvalidator` (DDR-06), Auth Hardening & Flash Error di `Login.tsx`

**Files:**
- Create: `app/Support/SessionInvalidator.php`
- Modify: `app/Http/Controllers/ProfileSessionController.php:32-52`
- Modify: `app/Http/Controllers/Auth/PasswordController.php:29-34`
- Modify: `app/Http/Controllers/Auth/NewPasswordController.php:46-56`
- Modify: `app/Http/Controllers/Auth/ConfirmablePasswordController.php:26-36`
- Modify: `app/Http/Controllers/UserController.php:213-247`
- Modify: `routes/auth.php:30-31, 49`
- Modify: `app/Support/LoginActivityRecorder.php:42-53`
- Modify: `resources/js/Pages/Auth/Login.tsx:1-42`
- Test: `tests/Feature/Wave1AuthSessionHardeningTest.php`

**Interfaces:**
- Produces: `SessionInvalidator::invalidateOthers(User $user, ?string $currentSessionId): void` and `SessionInvalidator::invalidateAll(User $user): void`.

- [ ] **Step 1: Write failing tests for session invalidation, inactive reset rejection, confirm-password string validation & array email guard**

Create `tests/Feature/Wave1AuthSessionHardeningTest.php`:

```php
<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

function seedSession(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome Windows',
        'payload' => base64_encode('test'),
        'last_activity' => now()->timestamp,
    ]);
}

it('invalidates other sessions and rotates remember_token on password update', function () {
    $user = userWithRole('kasubag');
    $oldToken = Str::random(60);
    $user->forceFill(['remember_token' => $oldToken])->saveQuietly();
    seedSession($user, 'other-device-session');

    $this->actingAs($user)
        ->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe($oldToken);
});

it('rejects password reset for inactive user and invalidates sessions for active user reset', function () {
    $inactive = userWithRole('kasubag');
    $inactive->update(['is_active' => false]);
    $inactiveToken = Password::createToken($inactive);

    $this->post(route('password.store'), [
        'token' => $inactiveToken,
        'email' => $inactive->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertSessionHasErrors('email');

    $active = userWithRole('kasubag');
    seedSession($active, 'active-reset-session');
    $activeToken = Password::createToken($active);

    $this->post(route('password.store'), [
        'token' => $activeToken,
        'email' => $active->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertRedirect(route('login'));

    expect(DB::table('sessions')->where('id', 'active-reset-session')->exists())->toBeFalse();
});

it('invalidates target user sessions and rotates remember_token when admin deactivates or resets password', function () {
    $superAdmin = userWithRole('super-admin');
    $target = userWithRole('admin_kecamatan', makeKecamatan());
    $oldToken = Str::random(60);
    $target->forceFill(['remember_token' => $oldToken])->saveQuietly();
    seedSession($target, 'target-session-1');

    $this->actingAs($superAdmin)
        ->patch(route('users.toggle-status', $target))
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'target-session-1')->exists())->toBeFalse()
        ->and($target->fresh()->remember_token)->not->toBe($oldToken);
});

it('validates password as string on confirm-password and ignores array email in LoginActivityRecorder', function () {
    $user = userWithRole('kasubag');

    $this->actingAs($user)
        ->post('/confirm-password', ['password' => ['not-a-string']])
        ->assertSessionHasErrors('password');

    $this->actingAs($user)
        ->post('/logout', ['email' => ['array-input']])
        ->assertRedirect('/');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Wave1AuthSessionHardeningTest.php --compact`
Expected: FAIL (sessions remain alive, inactive reset succeeds, `TypeError`/array-to-string crash).

- [ ] **Step 3: Implement `SessionInvalidator`, Auth controllers, routes, `LoginActivityRecorder` & `Login.tsx`**

Create `app/Support/SessionInvalidator.php`:
```php
<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Memutus sesi di tabel `sessions` sekaligus memutar `remember_token` agar cookie ingat-saya ikut hangus. */
final class SessionInvalidator
{
    public static function invalidateOthers(User $user, ?string $currentSessionId): void
    {
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
            ->delete();

        self::rotateRememberToken($user);
    }

    public static function invalidateAll(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();

        self::rotateRememberToken($user);
    }

    public static function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
```

Update `app/Http/Controllers/ProfileSessionController.php`:
- Replace `destroyOthers` body with `SessionInvalidator::invalidateOthers($request->user(), $request->session()->getId());`, and in `destroy()` call `SessionInvalidator::rotateRememberToken($request->user());`.

Update `app/Http/Controllers/Auth/PasswordController.php`:
- After `$request->user()->update(...)`, call `SessionInvalidator::invalidateOthers($request->user(), $request->session()->getId());`.

Update `app/Http/Controllers/Auth/NewPasswordController.php`:
- Pass `[...$request->only('email', 'password', 'password_confirmation', 'token'), 'is_active' => true]` to `Password::reset(...)`.
- Inside callback after `$user->forceFill(...)->save()`, call `SessionInvalidator::invalidateAll($user);`.

Update `app/Http/Controllers/Auth/ConfirmablePasswordController.php:26-36`:
```php
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $validated['password'],
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }
```

Update `routes/auth.php`:
- Line 30-31: `Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');`
- Line 49: `Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:6,1');`

Update `app/Http/Controllers/UserController.php`:
- In `update()`: when `$request->filled('password') || ! $request->boolean('is_active')`, call `DB::afterCommit(fn () => SessionInvalidator::invalidateAll($user->fresh() ?? $user));`.
- In `toggleStatus()`: when `! $locked->is_active`, call `DB::afterCommit(fn () => SessionInvalidator::invalidateAll($locked));`.

Update `app/Support/LoginActivityRecorder.php:48`:
```php
        $rawIdentifier = $request->input('email', '');
```
and pass `'identifier' => $this->identifier(is_string($rawIdentifier) ? $rawIdentifier : ''),`.

Update `resources/js/Pages/Auth/Login.tsx`:
- Import `usePage` from `@inertiajs/react` and `PageProps` from `@/types`.
- Read `const { flash } = usePage<PageProps>().props;` and render `flash?.error` above the form:
```tsx
            {flash?.error && (
                <div role="alert" className="mb-5 rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm font-medium text-red-700">
                    {flash.error}
                </div>
            )}
```

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/Wave1AuthSessionHardeningTest.php tests/Feature/Auth/PasswordUpdateTest.php tests/Feature/Auth/PasswordResetTest.php tests/Feature/Auth/PasswordConfirmationTest.php tests/Feature/UserLoginSecurityTest.php tests/Feature/ProfileSessionTest.php tests/Feature/LoginLogTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```powershell
git add app/Support/SessionInvalidator.php app/Http/Controllers/ProfileSessionController.php app/Http/Controllers/Auth/PasswordController.php app/Http/Controllers/Auth/NewPasswordController.php app/Http/Controllers/Auth/ConfirmablePasswordController.php app/Http/Controllers/UserController.php routes/auth.php app/Support/LoginActivityRecorder.php resources/js/Pages/Auth/Login.tsx tests/Feature/Wave1AuthSessionHardeningTest.php
git commit -m "fix(auth): centralize SessionInvalidator (DDR-06), throttle auth endpoints, and render flash error on Login"
```

---

### Task 8: Verifikasi Akhir Wave 1 (Pint, TypeScript, Vite Build & Regresi Test)

**Files:**
- Verify all modified PHP & TSX files from Tasks 1–7.

- [ ] **Step 1: Format modified PHP files with Pint**

Run: `vendor/bin/pint --dirty --format agent`
Expected: Exit code 0, clean formatting.

- [ ] **Step 2: Run full Wave 1 regression test group**

Run:
```powershell
php artisan test tests/Feature/Wave1PolicyAccessTest.php tests/Feature/UserAccessGuardWave1Test.php tests/Feature/Wave1UserAndRoleIntegrityTest.php tests/Feature/Wave1WorkflowHardeningTest.php tests/Feature/Wave1AuthSessionHardeningTest.php tests/Feature/AccessGuardTest.php tests/Feature/WorkflowSettingsTest.php tests/Feature/ApprovalPermissionTest.php tests/Feature/ApprovalReassignTest.php tests/Feature/ApprovalWorkflowServiceTest.php tests/Feature/PegawaiServiceTest.php tests/Feature/PegawaiCreateUserTest.php tests/Feature/UserControllerTest.php tests/Feature/RoleDelegationTest.php tests/Feature/NotificationInboxTest.php tests/Feature/ActivityFeedTest.php tests/Feature/UserLoginSecurityTest.php tests/Feature/ProfileSessionTest.php tests/Feature/AssetManageTest.php tests/Feature/AssetRequestControllerTest.php --compact
```
Expected: All tests PASS.

- [ ] **Step 3: Verify TypeScript & Vite production build**

Run: `npm run build`
Expected: `tsc` exits 0 and `vite build` succeeds cleanly.

- [ ] **Step 4: Commit any Pint formatting diff (if any) & check git status**

Run: `git status -sb`
Expected: Working tree clean (aside from untracked `scripts/manual-book/`).
