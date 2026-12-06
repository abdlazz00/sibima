<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Pegawai;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class, WorkflowDefinitionSeeder::class]);

    $this->kecamatan = Unit::create(['name' => 'Kecamatan Sagulung', 'type' => 'kecamatan']);
    $this->kelurahan = Unit::create(['name' => 'Kelurahan Sei Lekop', 'type' => 'kelurahan', 'parent_id' => $this->kecamatan->id]);

    $this->superAdmin = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $this->superAdmin->assignRole('super-admin');
});

it('shares auth.user.role_label from role display_name and wraps auth and notifications in lazy closures', function () {
    $customRole = Role::create([
        'name' => 'koordinator_bmd',
        'display_name' => 'Koordinator BMD Khusus',
        'unit_scope' => 'all',
        'guard_name' => 'web',
    ]);
    $customRole->givePermissionTo('dashboard.view');

    $user = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $user->assignRole($customRole);

    // Verify lazy closure structure directly on HandleInertiaRequests::share()
    $request = Request::create('/dashboard', 'GET');
    $request->setUserResolver(fn () => $user);

    $shared = app(HandleInertiaRequests::class)->share($request);

    expect($shared['auth'])->toBeInstanceOf(Closure::class)
        ->and($shared['notifications'])->toBeInstanceOf(Closure::class);

    // Verify rendered Inertia props contain role_label using display_name
    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.role_label', 'Koordinator BMD Khusus')
        );
});

it('exposes per-target can_manage on users index/show and filtered edit contracts with dynamic roleLocked', function () {
    // Sub-admin with own scope, user.view + user.manage-access only (cannot reset password, toggle status, or delete)
    $subAdminRole = Role::create([
        'name' => 'sub_admin_user',
        'display_name' => 'Sub Admin User',
        'unit_scope' => 'binaan',
        'guard_name' => 'web',
    ]);
    $subAdminRole->syncPermissions(['dashboard.view', 'user.view', 'user.manage-access']);

    $subAdmin = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $subAdmin->assignRole($subAdminRole);

    $staffRole = Role::create([
        'name' => 'staf_ringan',
        'display_name' => 'Staf Ringan',
        'unit_scope' => 'own',
        'guard_name' => 'web',
    ]);
    $staffRole->syncPermissions(['dashboard.view']);

    $staff = User::factory()->create(['unit_id' => $this->kelurahan->id]);
    $staff->assignRole($staffRole);

    // Index: subAdmin can manage staff, CANNOT manage superAdmin
    $this->actingAs($subAdmin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('users.data', function ($rows) use ($staff) {
                $collection = collect($rows);
                $superRow = $collection->firstWhere('id', $this->superAdmin->id);
                $staffRow = $collection->firstWhere('id', $staff->id);

                return $superRow !== null && $superRow['can_manage'] === false
                    && $staffRow !== null && $staffRow['can_manage'] === true;
            })
        );

    // Show: subAdmin viewing superAdmin gets all management flags false
    $this->actingAs($subAdmin)
        ->get(route('users.show', $this->superAdmin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageAccess', false)
            ->where('can.toggleStatus', false)
            ->where('can.delete', false)
        );

    // Show: superAdmin viewing self gets toggleStatus=false & delete=false
    $this->actingAs($this->superAdmin)
        ->get(route('users.show', $this->superAdmin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageAccess', true)
            ->where('can.toggleStatus', false)
            ->where('can.delete', false)
        );

    // Edit: subAdmin editing staff -> no dead units prop, super-admin role filtered out, permissionGroups filtered, allowedScopes=['own','binaan']
    $this->actingAs($subAdmin)
        ->get(route('users.edit', $staff))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('units')
            ->where('roles', fn ($roles) => ! collect($roles)->contains('name', 'super-admin')
                && collect($roles)->contains('name', 'staf_ringan'))
            ->where('permissionGroups', fn ($groups) => ! collect($groups)->flatten()->contains('pengaturan.role')
                && collect($groups)->flatten()->contains('dashboard.view'))
            ->where('roleLocked', false)
            ->where('canToggleStatus', false)
            ->where('canDelete', false)
            ->where('canEditEmail', false)
            ->where('allowedScopes', ['own', 'binaan'])
        );

    // Edit: sole AccessGuard holder editing self -> roleLocked=true, canEditEmail=true, canToggleStatus=false, canDelete=false
    $this->actingAs($this->superAdmin)
        ->get(route('users.edit', $this->superAdmin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('units')
            ->where('roleLocked', true)
            ->where('canToggleStatus', false)
            ->where('canDelete', false)
            ->where('canEditEmail', true)
            ->where('allowedScopes', ['own', 'binaan', 'all'])
        );
});

it('exposes per-row can_manage on roles index', function () {
    $roleManagerRole = Role::create([
        'name' => 'role_manager',
        'display_name' => 'Pengelola Role Terbatas',
        'unit_scope' => 'all',
        'guard_name' => 'web',
    ]);
    $roleManagerRole->syncPermissions(['dashboard.view', 'pengaturan.role']);

    $roleManager = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $roleManager->assignRole($roleManagerRole);

    $this->actingAs($roleManager)
        ->get(route('roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('roles', function ($roles) {
                $superRow = collect($roles)->firstWhere('name', 'super-admin');
                $ownRow = collect($roles)->firstWhere('name', 'role_manager');

                return $superRow !== null && $superRow['can_manage'] === false
                    && $ownRow !== null && $ownRow['can_manage'] === true;
            })
        );
});

it('exposes pegawai can.update, defaultUnitId, gates show roles on createUser, and redirects destroy to pegawais.index', function () {
    $operator = User::factory()->create(['unit_id' => $this->kelurahan->id]);
    $operator->assignRole('admin_kelurahan');

    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kelurahan->id]);

    $this->actingAs($operator)
        ->get(route('pegawais.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.update', true)
            ->where('can.manageAccess', false)
        );

    $this->actingAs($operator)
        ->get(route('pegawais.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('defaultUnitId', $this->kelurahan->id)
        );

    // admin_kelurahan does not have pegawai.create-user -> roles should be empty
    $this->actingAs($operator)
        ->get(route('pegawais.show', $pegawai))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('roles', [])
            ->where('can.createUser', false)
            ->where('can.manageAccess', false)
        );

    // destroy redirects explicitly to pegawais.index (not back to deleted show URL)
    $this->actingAs($operator)
        ->from(route('pegawais.show', $pegawai))
        ->delete(route('pegawais.destroy', $pegawai))
        ->assertRedirect(route('pegawais.index'));
});

it('filters asset mutations by status when provided without polluting filters when omitted', function () {
    $category = AssetCategory::factory()->subcategory()->create();
    $assetA = Asset::factory()->create(['unit_id' => $this->kecamatan->id, 'category_id' => $category->id]);
    $assetB = Asset::factory()->create(['unit_id' => $this->kecamatan->id, 'category_id' => $category->id]);

    $pending = AssetMutation::create([
        'nomor_mutasi' => 'MUT/W3/001',
        'jenis_mutasi' => 'kec_ke_kel',
        'origin_unit_id' => $this->kecamatan->id,
        'destination_unit_id' => $this->kelurahan->id,
        'tanggal_mutasi' => '2026-05-01',
        'status' => 'pending',
        'created_by' => $this->superAdmin->id,
    ]);
    $pending->items()->create(['asset_id' => $assetA->id]);

    $approved = AssetMutation::create([
        'nomor_mutasi' => 'MUT/W3/002',
        'jenis_mutasi' => 'kec_ke_kel',
        'origin_unit_id' => $this->kecamatan->id,
        'destination_unit_id' => $this->kelurahan->id,
        'tanggal_mutasi' => '2026-05-02',
        'status' => 'approved',
        'created_by' => $this->superAdmin->id,
    ]);
    $approved->items()->create(['asset_id' => $assetB->id]);

    // With ?status=pending -> only pending mutation returned
    $this->actingAs($this->superAdmin)
        ->get('/asset-mutations?status=pending')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('mutations.data', 1)
            ->where('mutations.data.0.id', $pending->id)
            ->where('filters.status', 'pending')
        );

    // Without status -> filters array does not inject status key
    $this->actingAs($this->superAdmin)
        ->get('/asset-mutations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('mutations.data', 2)
            ->where('filters', ['per_page' => 15])
        );
});

it('omits expired sessions older than session lifetime and shares aktivitasFilter on profile edit', function () {
    $user = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $lifetimeMinutes = (int) config('session.lifetime', 120);

    DB::table(config('session.table', 'sessions'))->insert([
        [
            'id' => 'active-session-w3',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'Chrome',
            'payload' => '',
            'last_activity' => now()->subMinutes(5)->timestamp,
        ],
        [
            'id' => 'expired-session-w3',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.2',
            'user_agent' => 'Chrome',
            'payload' => '',
            'last_activity' => now()->subMinutes($lifetimeMinutes + 30)->timestamp,
        ],
    ]);

    $this->actingAs($user)
        ->get('/profile?filter=login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('sessions', 1)
            ->where('sessions.0.ref', hash('sha256', 'active-session-w3'))
            ->where('aktivitasFilter', 'login')
        );
});

it('returns 403 before validation for unauthorized callers sending empty payloads to reject, cancel, and reassign', function () {
    $submitter = User::factory()->create(['unit_id' => $this->kecamatan->id]);
    $submitter->assignRole('admin_kecamatan');

    $outsider = User::factory()->create(['unit_id' => $this->kelurahan->id]);
    $outsider->assignRole('admin_kelurahan');

    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/W3/AUTH/001',
        'tanggal_penerimaan' => '2026-05-01',
        'no_kontrak_spk' => 'SPK-W3',
        'unit_id' => $this->kecamatan->id,
        'created_by' => $submitter->id,
        'status' => 'submitted',
    ]);

    $approvalRequest = app(ApprovalWorkflowService::class)->submit($ba, 'penerimaan_aset', $submitter);

    $this->actingAs($outsider)
        ->post(route('approval-requests.reject', $approvalRequest), [])
        ->assertForbidden();

    $this->actingAs($outsider)
        ->post(route('approval-requests.cancel', $approvalRequest), [])
        ->assertForbidden();

    $this->actingAs($outsider)
        ->post(route('approval-requests.reassign', $approvalRequest), [])
        ->assertForbidden();
});

it('rejects malformed email and short explicit password in sibima:create-super-admin', function () {
    $this->artisan('sibima:create-super-admin', [
        'email' => 'bukan-email-valid',
    ])->assertFailed();

    $this->artisan('sibima:create-super-admin', [
        'email' => 'valid@sagulung.go.id',
        '--password' => '123',
    ])->assertFailed();

    expect(User::where('email', 'bukan-email-valid')->exists())->toBeFalse()
        ->and(User::where('email', 'valid@sagulung.go.id')->exists())->toBeFalse();
});

it('normalizes mixed-case emails across user/pegawai/profile requests and safely rejects array current_password', function () {
    // 1. CreatePegawaiUserRequest normalizes mixed-case email
    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kelurahan->id]);
    $this->actingAs($this->superAdmin)
        ->post(route('pegawais.create-user', $pegawai), [
            'email' => '  Mixed.Pegawai@Sagulung.GO.ID ',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'admin_kelurahan',
        ])
        ->assertSessionHasNoErrors();

    $createdUser = User::where('email', 'mixed.pegawai@sagulung.go.id')->first();
    expect($createdUser)->not->toBeNull();

    // 2. UpdateUserRequest normalizes mixed-case email
    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $createdUser), [
            'email' => '  Updated.Email@Sagulung.GO.ID ',
            'is_active' => true,
            'role' => 'admin_kelurahan',
            'direct_permissions' => [],
            'unit_scope_override' => null,
        ])
        ->assertSessionHasNoErrors();

    expect($createdUser->fresh()->email)->toBe('updated.email@sagulung.go.id');

    // 3. ProfileUpdateRequest normalizes mixed-case email AND rejects array current_password cleanly with validation error (not 500)
    $profileUser = User::factory()->create(['email' => 'profil@sagulung.go.id']);

    $this->actingAs($profileUser)
        ->patch('/profile', [
            'name' => $profileUser->name,
            'email' => 'profil@sagulung.go.id',
            'current_password' => ['not-a-string'],
        ])
        ->assertSessionHasErrors('current_password');

    $this->actingAs($profileUser)
        ->patch('/profile', [
            'name' => $profileUser->name,
            'email' => '  Profil.Baru@Sagulung.GO.ID ',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect($profileUser->fresh()->email)->toBe('profil.baru@sagulung.go.id');
});
