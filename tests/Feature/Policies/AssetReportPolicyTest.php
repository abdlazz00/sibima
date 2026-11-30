<?php

use App\Models\Asset;
use App\Models\AssetReport;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WorkflowDefinitionSeeder;

beforeEach(function () {
    (new RoleSeeder)->run();
    (new PermissionSeeder)->run();
    (new WorkflowDefinitionSeeder)->run();

    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan A');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan B');
    $this->assetKelA = Asset::factory()->create(['unit_id' => $this->kelA->id]);
    $this->assetKelB = Asset::factory()->create(['unit_id' => $this->kelB->id]);
});

function reportRoleUser(string $roleName, array $permissions, string $scope = 'own', ?Unit $unit = null): User
{
    $role = Role::create([
        'name' => $roleName,
        'display_name' => $roleName,
        'unit_scope' => $scope,
        'is_system' => false,
    ]);
    $role->syncPermissions($permissions);

    $user = User::factory()->create(['unit_id' => $unit?->id]);
    $user->assignRole($role);

    return $user;
}

it('authorizes viewAny strictly by laporan-insiden.view', function () {
    $viewer = reportRoleUser('rep_viewer', ['laporan-insiden.view'], 'own', $this->kelA);
    $noView = reportRoleUser('rep_no_view', ['laporan-insiden.create'], 'own', $this->kelA);

    expect($viewer->can('viewAny', AssetReport::class))->toBeTrue()
        ->and($noView->can('viewAny', AssetReport::class))->toBeFalse();
});

it('authorizes create for scoped holders and global all-scope accounts including super-admin', function () {
    $superAdmin = userWithRole('super-admin');
    $unitCreator = reportRoleUser('rep_creator', ['laporan-insiden.create'], 'own', $this->kelA);
    $unitlessOwn = reportRoleUser('rep_unitless_own', ['laporan-insiden.create'], 'own', null);
    $noCreate = reportRoleUser('rep_no_create', ['laporan-insiden.view'], 'all', $this->kec);

    expect($superAdmin->can('create', AssetReport::class))->toBeTrue()
        ->and($superAdmin->can('create', [AssetReport::class, $this->assetKelA]))->toBeTrue()
        ->and($superAdmin->can('create', [AssetReport::class, $this->assetKelB]))->toBeTrue()
        ->and($unitCreator->can('create', AssetReport::class))->toBeTrue()
        ->and($unitCreator->can('create', [AssetReport::class, $this->assetKelA]))->toBeTrue()
        ->and($unitCreator->can('create', [AssetReport::class, $this->assetKelB]))->toBeFalse()
        ->and($unitlessOwn->can('create', AssetReport::class))->toBeFalse()
        ->and($noCreate->can('create', AssetReport::class))->toBeFalse();

    Role::findByName('super-admin')->revokePermissionTo('laporan-insiden.create');

    expect($superAdmin->fresh()->can('create', AssetReport::class))->toBeFalse();
});

it('requires laporan-insiden.view on detail view unless user is creator with create permission or an approval inspector', function () {
    $creator = reportRoleUser('rep_sub_creator', ['laporan-insiden.create'], 'own', $this->kelA);
    $noViewSameUnit = reportRoleUser('rep_sub_noview', ['dashboard.view'], 'own', $this->kelA);
    $viewerSameUnit = reportRoleUser('rep_sub_viewer', ['laporan-insiden.view'], 'own', $this->kelA);
    $viewerOtherUnit = reportRoleUser('rep_sub_other', ['laporan-insiden.view'], 'own', $this->kelB);
    $approverNoView = reportRoleUser('rep_sub_approver', ['persetujuan.act'], 'own', $this->kelB);

    $report = AssetReport::factory()->create([
        'asset_id' => $this->assetKelA->id,
        'unit_id' => $this->kelA->id,
        'created_by' => $creator->id,
    ]);
    $approval = app(ApprovalWorkflowService::class)->submit($report, 'lapor_rusak_hilang', $creator);

    expect($noViewSameUnit->can('view', $report))->toBeFalse()
        ->and($viewerOtherUnit->can('view', $report))->toBeFalse()
        ->and($viewerSameUnit->can('view', $report))->toBeTrue()
        ->and($creator->can('view', $report))->toBeTrue()
        ->and($approverNoView->can('view', $report))->toBeFalse();

    $kasubag = userWithRole('kasubag', $this->kec);
    app(ApprovalWorkflowService::class)->reassign($approval, $kasubag, $approverNoView, 'Alihkan pemeriksaan', 1);

    expect($approverNoView->fresh()->can('view', $report->fresh()))->toBeTrue();
});
