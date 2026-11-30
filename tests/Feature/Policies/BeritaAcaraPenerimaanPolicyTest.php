<?php

use App\Enums\BeritaAcaraStatus;
use App\Models\BeritaAcaraPenerimaan;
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
    $this->kel = makeKelurahan($this->kec, 'Kelurahan A');
    $this->otherKec = makeKecamatan('Kecamatan Lain');
});

function baRoleUser(string $roleName, array $permissions, string $scope = 'own', ?Unit $unit = null): User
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

function makePolicyBa(Unit $unit, User $creator, BeritaAcaraStatus $status = BeritaAcaraStatus::Draft): BeritaAcaraPenerimaan
{
    return BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/POL/'.uniqid(),
        'tanggal_penerimaan' => '2026-10-10',
        'no_kontrak_spk' => 'SPK/POL',
        'unit_id' => $unit->id,
        'created_by' => $creator->id,
        'status' => $status,
    ]);
}

it('authorizes viewAny strictly by penerimaan.view', function () {
    $viewer = baRoleUser('ba_viewer', ['penerimaan.view'], 'own', $this->kec);
    $noView = baRoleUser('ba_no_view', ['penerimaan.create'], 'own', $this->kec);

    expect($viewer->can('viewAny', BeritaAcaraPenerimaan::class))->toBeTrue()
        ->and($noView->can('viewAny', BeritaAcaraPenerimaan::class))->toBeFalse();
});

it('authorizes create for unit-bound holders and all-scope users without a unit including super-admin', function () {
    $superAdmin = userWithRole('super-admin');
    $unitCreator = baRoleUser('ba_creator', ['penerimaan.create'], 'own', $this->kec);
    $unitlessOwn = baRoleUser('ba_unitless_own', ['penerimaan.create'], 'own', null);
    $noPerm = baRoleUser('ba_no_create', ['penerimaan.view'], 'all', $this->kec);

    expect($superAdmin->can('create', BeritaAcaraPenerimaan::class))->toBeTrue()
        ->and($unitCreator->can('create', BeritaAcaraPenerimaan::class))->toBeTrue()
        ->and($unitlessOwn->can('create', BeritaAcaraPenerimaan::class))->toBeFalse()
        ->and($noPerm->can('create', BeritaAcaraPenerimaan::class))->toBeFalse();

    Role::findByName('super-admin')->revokePermissionTo('penerimaan.create');

    expect($superAdmin->fresh()->can('create', BeritaAcaraPenerimaan::class))->toBeFalse();
});

it('allows viewing a draft in scope for any draft write permission and blocks view-only or out-of-scope users', function (string $permission) {
    $owner = baRoleUser('owner_'.str_replace('.', '_', $permission), ['penerimaan.create'], 'own', $this->kec);
    $peer = baRoleUser('peer_'.str_replace('.', '_', $permission), [$permission], 'own', $this->kec);
    $draft = makePolicyBa($this->kec, $owner, BeritaAcaraStatus::Draft);

    expect($peer->can('view', $draft))->toBeTrue();
})->with(['penerimaan.create', 'penerimaan.update', 'penerimaan.delete']);

it('forbids view-only users and other-unit users from viewing a draft', function () {
    $owner = baRoleUser('draft_owner', ['penerimaan.create'], 'own', $this->kec);
    $viewOnly = baRoleUser('draft_viewer', ['penerimaan.view'], 'own', $this->kec);
    $otherUnit = baRoleUser('draft_other', ['penerimaan.view', 'penerimaan.update'], 'own', $this->otherKec);
    $globalNonOwner = baRoleUser('draft_global', ['penerimaan.view', 'penerimaan.update'], 'all', null);
    $draft = makePolicyBa($this->kec, $owner, BeritaAcaraStatus::Draft);

    expect($viewOnly->can('view', $draft))->toBeFalse()
        ->and($otherUnit->can('view', $draft))->toBeFalse()
        ->and($globalNonOwner->can('view', $draft))->toBeFalse();
});

it('lets super-admin view, update, and delete a draft they created even with null unit_id', function () {
    $superAdmin = userWithRole('super-admin');
    $draft = makePolicyBa($this->kec, $superAdmin, BeritaAcaraStatus::Draft);

    expect($superAdmin->can('view', $draft))->toBeTrue()
        ->and($superAdmin->can('update', $draft))->toBeTrue()
        ->and($superAdmin->can('delete', $draft))->toBeTrue();
});

it('enforces update and delete strictly per permission and draft status', function () {
    $creatorOnly = baRoleUser('u_create', ['penerimaan.create'], 'own', $this->kec);
    $updaterOnly = baRoleUser('u_update', ['penerimaan.update'], 'own', $this->kec);
    $deleterOnly = baRoleUser('u_delete', ['penerimaan.delete'], 'own', $this->kec);
    $draft = makePolicyBa($this->kec, $creatorOnly, BeritaAcaraStatus::Draft);
    $submitted = makePolicyBa($this->kec, $creatorOnly, BeritaAcaraStatus::Submitted);

    expect($creatorOnly->can('update', $draft))->toBeFalse()
        ->and($creatorOnly->can('delete', $draft))->toBeFalse()
        ->and($updaterOnly->can('update', $draft))->toBeTrue()
        ->and($updaterOnly->can('delete', $draft))->toBeFalse()
        ->and($deleterOnly->can('update', $draft))->toBeFalse()
        ->and($deleterOnly->can('delete', $draft))->toBeTrue()
        ->and($updaterOnly->can('update', $submitted))->toBeFalse()
        ->and($deleterOnly->can('delete', $submitted))->toBeFalse();
});

it('requires penerimaan.view for submitted documents unless the user is creator with create permission or an approval inspector', function () {
    $creator = baRoleUser('sub_creator', ['penerimaan.create'], 'own', $this->kec);
    $noPermPeer = baRoleUser('sub_noperm', ['dashboard.view'], 'own', $this->kec);
    $viewerSameUnit = baRoleUser('sub_viewer', ['penerimaan.view'], 'own', $this->kec);
    $viewerOtherUnit = baRoleUser('sub_other', ['penerimaan.view'], 'own', $this->otherKec);
    $approverNoView = baRoleUser('sub_approver', ['persetujuan.act'], 'own', $this->otherKec);

    $ba = makePolicyBa($this->kec, $creator, BeritaAcaraStatus::Submitted);
    $request = app(ApprovalWorkflowService::class)->submit($ba, 'penerimaan_aset', $creator);

    expect($noPermPeer->can('view', $ba))->toBeFalse()
        ->and($viewerOtherUnit->can('view', $ba))->toBeFalse()
        ->and($viewerSameUnit->can('view', $ba))->toBeTrue()
        ->and($creator->can('view', $ba))->toBeTrue()
        ->and($approverNoView->can('view', $ba))->toBeFalse();

    // Reassigning approval to a user without penerimaan.view still lets them inspect and act.
    $kasubag = userWithRole('kasubag', $this->kec);
    app(ApprovalWorkflowService::class)->reassign($request, $kasubag, $approverNoView, 'Alihkan verifikasi', 1);

    expect($approverNoView->fresh()->can('view', $ba->fresh()))->toBeTrue();
});
