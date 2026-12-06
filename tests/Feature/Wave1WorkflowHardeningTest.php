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
