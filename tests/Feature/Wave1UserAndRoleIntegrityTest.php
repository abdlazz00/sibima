<?php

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
    $thumbPath = app(ThumbnailService::class)->generate($path);
    $this->adminKec->update(['foto_profile' => $path]);

    expect($thumbPath)->not->toBeNull();
    Storage::disk('public')->assertExists($thumbPath);

    $this->actingAs($this->superAdmin)
        ->delete(route('users.destroy', $this->adminKec))
        ->assertRedirect(route('users.index'));

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertMissing($thumbPath);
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
