<?php

use App\Enums\AssetRequestStatus;
use App\Enums\AssetRequestType;
use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use App\Repositories\Contracts\AssetRepositoryInterface;
use App\Services\AssetReportService;
use App\Services\AssetRequestService;
use App\Support\DocumentSequence;
use Database\Seeders\WorkflowDefinitionSeeder;

beforeEach(function () {
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->kel = makeKelurahan($this->kec, 'Kelurahan A');
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->adminKel = userWithRole('admin_kelurahan', $this->kel);
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05']);
});

it('rolls AssetReport numbering past 9999 without lexicographic collision', function () {
    $year = now()->year;
    $asset1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'kondisi' => Kondisi::Baik]);
    $asset2 = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'kondisi' => Kondisi::Baik]);
    $asset3 = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'kondisi' => Kondisi::Baik]);

    AssetReport::factory()->create([
        'nomor_laporan' => "LP/{$year}/9999",
        'asset_id' => $asset1->id,
        'unit_id' => $this->kec->id,
        'created_by' => $this->adminKec->id,
    ]);

    $service = app(AssetReportService::class);
    $r10000 = $service->create([
        'asset_id' => $asset2->id,
        'jenis' => 'hilang',
        'tanggal_kejadian' => now()->toDateString(),
        'kronologi' => 'Hilang saat cek fisik',
    ], [], $this->adminKec);

    $r10001 = $service->create([
        'asset_id' => $asset3->id,
        'jenis' => 'hilang',
        'tanggal_kejadian' => now()->toDateString(),
        'kronologi' => 'Hilang berikutnya',
    ], [], $this->adminKec);

    expect($r10000->nomor_laporan)->toBe("LP/{$year}/10000")
        ->and($r10001->nomor_laporan)->toBe("LP/{$year}/10001");
});

it('rolls AssetRequest numbering past 9999 without lexicographic collision', function () {
    $year = now()->year;
    $pegawai = Pegawai::factory()->create(['unit_id' => $this->kel->id]);

    AssetRequest::factory()->create([
        'nomor_permohonan' => "PM/{$year}/9999",
        'unit_id' => $this->kel->id,
        'pegawai_id' => $pegawai->id,
        'category_id' => $this->sub->id,
        'created_by' => $this->adminKel->id,
    ]);

    $service = app(AssetRequestService::class);
    $r10000 = $service->create([
        'jenis' => 'pegawai',
        'pegawai_id' => $pegawai->id,
        'category_id' => $this->sub->id,
        'keterangan' => 'Permohonan 10000',
    ], $this->adminKel);

    $r10001 = $service->create([
        'jenis' => 'pegawai',
        'pegawai_id' => $pegawai->id,
        'category_id' => $this->sub->id,
        'keterangan' => 'Permohonan 10001',
    ], $this->adminKel);

    expect($r10000->nomor_permohonan)->toBe("PM/{$year}/10000")
        ->and($r10001->nomor_permohonan)->toBe("PM/{$year}/10001");
});

it('generates unique fulfillment mutation suffix even if an earlier mutation was deleted', function () {
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'current_holder_id' => null,
        'kondisi' => Kondisi::Baik,
    ]);

    $req = AssetRequest::factory()->unitRequest()->create([
        'nomor_permohonan' => 'PM/2026/0055',
        'unit_id' => $this->kel->id,
        'category_id' => $this->sub->id,
        'jumlah' => 1,
        'status' => AssetRequestStatus::Approved,
        'created_by' => $this->adminKel->id,
    ]);

    AssetMutation::create([
        'nomor_mutasi' => 'MUT/PM/2026/0055/2',
        'jenis_mutasi' => 'kec_ke_kel',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kel->id,
        'tanggal_mutasi' => now()->toDateString(),
        'status' => 'rejected',
        'created_by' => $this->adminKec->id,
    ]);

    $mutation = app(AssetRequestService::class)->fulfillUnit($req, [$asset->id], $this->adminKec);

    expect($mutation->nomor_mutasi)->toBe('MUT/PM/2026/0055/3');
});

it('ignores deeper hierarchical kode_barang segments in maxKodeBarangSuffix', function () {
    Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'kode_barang' => '1.3.2.05.02.04.009',
        'nomor_register' => 1,
    ]);
    Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'kode_barang' => '1.3.2.05.001',
        'nomor_register' => 1,
    ]);

    $max = app(AssetRepositoryInterface::class)->maxKodeBarangSuffix('1.3.2.05');

    expect($max)->toBe(1);
});

it('increments DocumentSequence atomically and synchronizes with higher pre-existing DB max', function () {
    expect(DocumentSequence::next('test:seq', 0))->toBe(1)
        ->and(DocumentSequence::next('test:seq', 0))->toBe(2)
        ->and(DocumentSequence::next('test:seq', 41))->toBe(42)
        ->and(DocumentSequence::next('test:seq', 0))->toBe(43);
});
