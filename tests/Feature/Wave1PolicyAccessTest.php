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
        ->get(route('asset-requests.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('pegawais', 1));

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
