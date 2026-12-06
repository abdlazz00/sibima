<?php

use App\Enums\AssetRequestStatus;
use App\Enums\AssetStatus;
use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use App\Services\AssetMutationEffect;
use App\Services\AssetMutationService;
use App\Services\AssetRequestService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->kel = makeKelurahan($this->kec, 'Kelurahan A');
    $this->superAdmin = userWithRole('super-admin');
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->adminKel = userWithRole('admin_kelurahan', $this->kel);
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
});

it('eager-loads items.asset on asset-mutations.index so UI displays actual asset names (H6)', function () {
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'nama_aset' => 'Laptop Dinas Khusus',
    ]);

    app(AssetMutationService::class)->submit([
        'nomor_mutasi' => 'MUT/IDX/001',
        'jenis_mutasi' => 'kec_ke_kel',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kel->id,
        'tanggal_mutasi' => now()->toDateString(),
    ], [['asset_id' => $asset->id]], $this->adminKec);

    $this->actingAs($this->adminKec)
        ->get(route('asset-mutations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mutations.data.0.items.0.asset.nama_aset', 'Laptop Dinas Khusus'));
});

it('rejects no-op Internal mutation to the same holder and rejects non-existent target holder (M4)', function () {
    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kec->id]);
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => $pegawai->id,
    ]);

    $service = app(AssetMutationService::class);

    expect(fn () => $service->submit([
        'nomor_mutasi' => 'MUT/NOOP/001',
        'jenis_mutasi' => 'internal',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kec->id,
        'tanggal_mutasi' => now()->toDateString(),
    ], [['asset_id' => $asset->id, 'target_holder_id' => $pegawai->id]], $this->adminKec))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $service->submit([
        'nomor_mutasi' => 'MUT/GHOST/001',
        'jenis_mutasi' => 'internal',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kec->id,
        'tanggal_mutasi' => now()->toDateString(),
    ], [['asset_id' => $asset->id, 'target_holder_id' => 999999]], $this->adminKec))
        ->toThrow(InvalidArgumentException::class);
});

it('re-validates target_holder_id existence and unit membership in AssetMutationEffect::apply (M4)', function () {
    $holderA = Pegawai::factory()->create(['unit_id' => $this->kec->id]);
    $holderB = Pegawai::factory()->create(['unit_id' => $this->kec->id]);
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => $holderA->id,
    ]);

    $mutation = app(AssetMutationService::class)->submit([
        'nomor_mutasi' => 'MUT/MOVED/001',
        'jenis_mutasi' => 'internal',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kec->id,
        'tanggal_mutasi' => now()->toDateString(),
    ], [['asset_id' => $asset->id, 'target_holder_id' => $holderB->id]], $this->adminKec);

    // Target holder transfers to another unit before approval
    $holderB->update(['unit_id' => $this->kel->id]);

    expect(fn () => app(AssetMutationEffect::class)->apply($mutation->fresh()))
        ->toThrow(InvalidArgumentException::class);

    // Target holder deleted (nullOnDelete sets target_holder_id = null) before Internal approval
    $holderB->update(['unit_id' => $this->kec->id]);
    $holderB->delete();

    expect(fn () => app(AssetMutationEffect::class)->apply($mutation->fresh()))
        ->toThrow(InvalidArgumentException::class);
});

it('omits the holder from the Pengembalian history when the previous holder was deleted', function () {
    $holder = Pegawai::factory()->create(['unit_id' => $this->kec->id, 'nama' => 'Pegawai Lama']);
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => $holder->id,
    ]);

    $mutation = app(AssetMutationService::class)->submit([
        'nomor_mutasi' => 'MUT/RET/001',
        'jenis_mutasi' => 'pengembalian',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kec->id,
        'tanggal_mutasi' => now()->toDateString(),
        'keterangan' => 'Pensiun',
    ], [['asset_id' => $asset->id]], $this->adminKec);

    $asset->update(['current_holder_id' => null]);
    $holder->delete();

    app(AssetMutationEffect::class)->apply($mutation->fresh());

    $history = $asset->histories()->latest('id')->firstOrFail();
    expect($history->keterangan)->toContain('Dikembalikan ke inventaris')->not->toContain('terhapus');
});

it('excludes and rejects assets held by employees when fulfilling a Unit request (H9)', function () {
    $pegawaiKec = Pegawai::factory()->create(['unit_id' => $this->kec->id]);
    $heldAsset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => $pegawaiKec->id,
        'kondisi' => Kondisi::Baik,
        'status' => AssetStatus::Aktif,
    ]);
    $freeAsset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => null,
        'kondisi' => Kondisi::Baik,
        'status' => AssetStatus::Aktif,
    ]);

    $req = AssetRequest::factory()->unitRequest()->create([
        'unit_id' => $this->kel->id,
        'category_id' => $this->sub->id,
        'jumlah' => 1,
        'status' => AssetRequestStatus::Approved,
        'created_by' => $this->adminKel->id,
    ]);

    $service = app(AssetRequestService::class);

    expect($service->eligibleAssets($req)->pluck('id')->all())->toBe([$freeAsset->id]);

    expect(fn () => $service->fulfillUnit($req, [$heldAsset->id], $this->adminKec))
        ->toThrow(InvalidArgumentException::class);
});

it('allows super-admin to close a Unit request safely even without approvalRequest record', function () {
    $req = AssetRequest::factory()->unitRequest()->create([
        'unit_id' => $this->kel->id,
        'category_id' => $this->sub->id,
        'jumlah' => 1,
        'status' => AssetRequestStatus::Approved,
        'created_by' => $this->adminKel->id,
    ]);

    app(AssetRequestService::class)->close($req, 'Stok habis', $this->superAdmin);

    expect($req->fresh()->status)->toBe(AssetRequestStatus::Cancelled);
});
