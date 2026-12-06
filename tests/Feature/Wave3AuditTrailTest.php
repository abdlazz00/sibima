<?php

use App\Enums\AssetReportStatus;
use App\Enums\AssetRequestStatus;
use App\Enums\AssetRequestType;
use App\Models\AssetCategory;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Services\ActivityLogPresenter;
use App\Services\PegawaiService;
use App\Services\WorkflowSettingsService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class, UnitSeeder::class, WorkflowDefinitionSeeder::class]);
});

it('authorizes activity log access by pengaturan.log-aktivitas permission instead of super-admin role', function () {
    $auditorRole = Role::create([
        'name' => 'auditor_log',
        'display_name' => 'Auditor Log',
        'unit_scope' => 'all',
        'guard_name' => 'web',
    ]);
    $auditorRole->givePermissionTo('pengaturan.log-aktivitas');

    $auditor = User::factory()->create();
    $auditor->assignRole($auditorRole);

    $this->actingAs($auditor)
        ->get(route('activity-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ActivityLogs/Index'));

    // Revoking pengaturan.log-aktivitas from super-admin denies access
    $superAdminRole = Role::findByName('super-admin');
    $superAdminRole->revokePermissionTo('pengaturan.log-aktivitas');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole($superAdminRole);

    $this->actingAs($superAdmin)
        ->get(route('activity-logs.index'))
        ->assertForbidden();
});

it('respects per_page, ignores malformed dates safely, and exposes permohonan module filter', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    for ($i = 1; $i <= 30; $i++) {
        activity('asset')->log("Aktivitas ke-{$i}");
    }

    $this->actingAs($admin)
        ->get(route('activity-logs.index', [
            'per_page' => 25,
            'start_date' => 'bukan-tanggal',
            'end_date' => '2026-99-99',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.per_page', 25)
            ->has('logs.data', 25)
            ->where('modules', fn ($modules) => collect($modules)->contains('value', 'permohonan'))
        );
});

it('logs AssetRequest lifecycle under permohonan and formats request/report enums and fulfilled_by in presenter', function () {
    $actor = User::factory()->create(['name' => 'Admin Pemroses']);
    $actor->assignRole('super-admin');
    $this->actingAs($actor);

    $unit = Unit::firstOrFail();
    $category = AssetCategory::factory()->create();
    $pegawai = Pegawai::factory()->create(['unit_id' => $unit->id]);

    $assetRequest = AssetRequest::create([
        'nomor_permohonan' => 'REQ/2026/0001',
        'jenis' => AssetRequestType::Pegawai,
        'pegawai_id' => $pegawai->id,
        'unit_id' => $unit->id,
        'category_id' => $category->id,
        'jumlah' => 2,
        'keterangan' => 'Kebutuhan operasional',
        'status' => AssetRequestStatus::Pending,
        'created_by' => $actor->id,
    ]);

    $assetRequest->update([
        'status' => AssetRequestStatus::Fulfilled,
        'fulfilled_by' => $actor->id,
    ]);

    $log = Activity::where('log_name', 'permohonan')
        ->where('subject_type', AssetRequest::class)
        ->where('subject_id', $assetRequest->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull();

    $presenter = app(ActivityLogPresenter::class);
    $formatted = $presenter->format($log->load(['causer.roles', 'subject']));

    expect($formatted['target'])->toBe('REQ/2026/0001')
        ->and($formatted['modul'])->toBe('permohonan')
        ->and($formatted['deskripsi'])->toContain('permohonan aset');

    $diffByKey = collect($formatted['diff'])->keyBy('key');
    expect($diffByKey->get('status')['old'])->toBe('Menunggu Persetujuan')
        ->and($diffByKey->get('status')['new'])->toBe('Dipenuhi')
        ->and($diffByKey->get('fulfilled_by')['new'])->toBe('Admin Pemroses');

    // Also verify AssetReportStatus formatting
    $reportActivity = activity('laporan')
        ->event('updated')
        ->withChanges([
            'old' => ['status' => AssetReportStatus::Pending->value],
            'attributes' => ['status' => AssetReportStatus::Approved->value],
        ])
        ->log('updated');

    $reportFormatted = $presenter->format($reportActivity);
    $reportDiff = collect($reportFormatted['diff'])->keyBy('key');

    expect($reportDiff->get('status')['old'])->toBe('Menunggu Persetujuan')
        ->and($reportDiff->get('status')['new'])->toBe('Disetujui');
});

it('logs role attributes and permission diffs as arrays and formats them without error', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    $role = Role::create([
        'name' => 'staf_uji',
        'display_name' => 'Staf Uji',
        'unit_scope' => 'own',
        'guard_name' => 'web',
    ]);
    $role->syncPermissions(['dashboard.view']);

    $this->actingAs($superAdmin)
        ->put(route('roles.update', $role), [
            'name' => 'staf_uji',
            'display_name' => 'Staf Uji Senior',
            'unit_scope' => 'binaan',
            'unit_head_of' => null,
            'description' => 'Deskripsi baru',
            'permissions' => ['dashboard.view', 'aset.view'],
        ])
        ->assertRedirect(route('roles.index'));

    $logs = Activity::where('log_name', 'role')
        ->where('subject_type', Role::class)
        ->where('subject_id', $role->id)
        ->where('event', 'updated')
        ->get();

    $hasAttrDiff = $logs->contains(fn (Activity $a) => ($a->attribute_changes['attributes']['display_name'] ?? null) === 'Staf Uji Senior'
        && ($a->attribute_changes['attributes']['unit_scope'] ?? null) === 'binaan');

    $permLog = $logs->first(fn (Activity $a) => is_array($a->attribute_changes['attributes']['permissions'] ?? null));

    expect($hasAttrDiff)->toBeTrue()
        ->and($permLog)->not->toBeNull()
        ->and($permLog->attribute_changes['old']['permissions'])->toBe(['dashboard.view'])
        ->and($permLog->attribute_changes['attributes']['permissions'])->toBe(['aset.view', 'dashboard.view']);

    // ActivityLogPresenter must format array diffs cleanly without throwing Array to string conversion
    $presenter = app(ActivityLogPresenter::class);
    $formatted = $presenter->format($permLog->load(['causer.roles', 'subject']));
    $permDiff = collect($formatted['diff'])->firstWhere('key', 'permissions');

    expect($permDiff)->not->toBeNull()
        ->and($permDiff['old'])->toBe('dashboard.view')
        ->and($permDiff['new'])->toBe('aset.view, dashboard.view');
});

it('logs role and direct permission diffs in PegawaiService::updateUserAccess only when changed', function () {
    $actor = User::factory()->create();
    $actor->assignRole('super-admin');
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->assignRole('lurah');

    $service = app(PegawaiService::class);

    // First call changes role and direct_permissions
    $service->updateUserAccess($target, 'admin_kelurahan', ['aset.print-label'], null);

    $changeLogs = Activity::where('log_name', 'user')
        ->where('subject_type', User::class)
        ->where('subject_id', $target->id)
        ->where('event', 'updated')
        ->get();

    $accessLog = $changeLogs->first(fn (Activity $a) => isset($a->attribute_changes['attributes']['roles']));

    expect($accessLog)->not->toBeNull()
        ->and($accessLog->attribute_changes['old']['roles'])->toBe(['lurah'])
        ->and($accessLog->attribute_changes['attributes']['roles'])->toBe(['admin_kelurahan'])
        ->and($accessLog->attribute_changes['old']['direct_permissions'])->toBe([])
        ->and($accessLog->attribute_changes['attributes']['direct_permissions'])->toBe(['aset.print-label']);

    $presenter = app(ActivityLogPresenter::class);
    $formatted = $presenter->format($accessLog);
    expect(collect($formatted['diff'])->firstWhere('key', 'roles')['new'])->toBe('admin_kelurahan');

    // Second call with identical access must NOT write another noisy log entry
    $countBefore = Activity::where('log_name', 'user')
        ->where('subject_type', User::class)
        ->where('subject_id', $target->id)
        ->count();

    $service->updateUserAccess($target->fresh(), 'admin_kelurahan', ['aset.print-label'], null);

    $countAfter = Activity::where('log_name', 'user')
        ->where('subject_type', User::class)
        ->where('subject_id', $target->id)
        ->count();

    expect($countAfter)->toBe($countBefore);
});

it('logs workflow update and reset step diffs under alur and formats them cleanly', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $workflow = WorkflowDefinition::where('code', 'penerimaan_aset')->firstOrFail();
    $service = app(WorkflowSettingsService::class);

    $service->update($workflow, [
        [
            'label' => 'Persetujuan Camat Langsung',
            'approver_type' => 'role',
            'approver_role' => 'camat',
            'approver_user_id' => null,
            'unit_scope' => 'subject',
        ],
    ], $admin);

    $service->reset($workflow->fresh(), $admin);

    $alurLogs = Activity::where('log_name', 'alur')
        ->where('subject_type', WorkflowDefinition::class)
        ->where('subject_id', $workflow->id)
        ->where('event', 'updated')
        ->orderBy('id')
        ->get();

    expect($alurLogs)->toHaveCount(2);

    $presenter = app(ActivityLogPresenter::class);
    foreach ($alurLogs as $alurLog) {
        $formatted = $presenter->format($alurLog->load(['causer.roles', 'subject']));
        $stepsDiff = collect($formatted['diff'])->firstWhere('key', 'steps');
        expect($stepsDiff)->not->toBeNull()
            ->and($stepsDiff['old'])->toBeString()
            ->and($stepsDiff['new'])->toBeString()
            ->and($stepsDiff['new'])->not->toBe('-');
    }
});
