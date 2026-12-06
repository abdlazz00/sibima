<?php

use App\Enums\AssetReportStatus;
use App\Enums\AssetReportType;
use App\Enums\AssetRequestStatus;
use App\Enums\AssetRequestType;
use App\Enums\BeritaAcaraStatus;
use App\Enums\Kondisi;
use App\Enums\MutationStatus;
use App\Enums\MutationType;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Pegawai;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan Tembesi');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan Sagulung Kota');
    $this->adminA = userWithRole('admin_kelurahan', $this->kelA);
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->parentCat = AssetCategory::create(['name' => 'Peralatan', 'code' => '02']);
    $this->subCat = AssetCategory::create(['name' => 'Elektronik', 'code' => '01', 'parent_id' => $this->parentCat->id]);
});

it('provides scoped, filter-aware, and sort-aware navigation on Assets/Show', function () {
    $a1 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Kursi Kantor',
        'kondisi' => 'baik',
        'nilai_perolehan' => 500000,
        'kode_barang' => '1.3.2.05.02.01.001',
        'nomor_register' => 1,
    ]);
    $a2 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'AC Split',
        'kondisi' => 'baik',
        'nilai_perolehan' => 4500000,
        'kode_barang' => '1.3.2.05.02.01.002',
        'nomor_register' => 1,
    ]);
    $a3 = Asset::factory()->create([
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Meja Rapat',
        'kondisi' => 'rusak_berat',
        'nilai_perolehan' => 2000000,
        'kode_barang' => '1.3.2.05.02.01.003',
        'nomor_register' => 1,
    ]);
    // Out-of-scope asset from another kelurahan must never appear in prev/next/total
    Asset::factory()->create([
        'unit_id' => $this->kelB->id,
        'category_id' => $this->subCat->id,
        'nama_aset' => 'Aset Kelurahan Lain',
        'kondisi' => 'baik',
        'nilai_perolehan' => 9900000,
        'kode_barang' => '1.3.2.05.02.01.004',
        'nomor_register' => 1,
    ]);

    // Default sort (nama_asc) without query: AC Split (1), Kursi Kantor (2), Meja Rapat (3)
    $this->actingAs($this->adminA)
        ->get(route('assets.show', $a1->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assets/Show')
            ->where('navigation.position', 2)
            ->where('navigation.total', 3)
            ->where('navigation.prev.url', route('assets.show', $a2->id))
            ->where('navigation.prev.label', 'AC Split')
            ->where('navigation.next.url', route('assets.show', $a3->id))
            ->where('navigation.next.label', 'Meja Rapat')
            ->where('navigation.backUrl', route('assets.index'))
        );

    // Filtered + sorted (kondisi=baik, urut=nilai_desc): AC Split (1), Kursi Kantor (2)
    $this->actingAs($this->adminA)
        ->get(route('assets.show', [$a2->id, 'kondisi' => 'baik', 'urut' => 'nilai_desc']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('assets.show', [$a1->id, 'kondisi' => 'baik', 'urut' => 'nilai_desc']))
            ->where('navigation.next.label', 'Kursi Kantor')
            ->where('navigation.backUrl', route('assets.index', ['kondisi' => 'baik', 'urut' => 'nilai_desc']))
        );

    // Tampering ?unit_id to another kelurahan must never leak out-of-scope records
    $this->actingAs($this->adminA)
        ->get(route('assets.show', [$a2->id, 'unit_id' => $this->kelB->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.total', 3)
            ->where('navigation.prev', null)
            ->where('navigation.next.label', 'Kursi Kantor')
        );
});

it('provides navigation on Penerimaan/Show respecting status filters and draft scope', function () {
    $ba1 = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-001',
        'tanggal_penerimaan' => '2026-01-10',
        'sumber_perolehan' => 'APBD',
        'no_kontrak_spk' => 'SPK-001',
        'vendor' => 'CV Satu',
        'unit_id' => $this->kec->id,
        'created_by' => $this->adminKec->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);
    $ba2 = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-002',
        'tanggal_penerimaan' => '2026-01-20',
        'sumber_perolehan' => 'APBD',
        'no_kontrak_spk' => 'SPK-002',
        'vendor' => 'CV Dua',
        'unit_id' => $this->kec->id,
        'created_by' => $this->adminKec->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);
    // Foreign unit draft must be excluded even for admin_kecamatan
    $adminB = userWithRole('admin_kelurahan', $this->kelB);
    BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA-FOREIGN',
        'tanggal_penerimaan' => '2026-01-25',
        'sumber_perolehan' => 'APBD',
        'no_kontrak_spk' => 'SPK-003',
        'vendor' => 'CV Tiga',
        'unit_id' => $this->kelB->id,
        'created_by' => $adminB->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);

    // Default sort is terbaru: ba2 (1), ba1 (2)
    $this->actingAs($this->adminKec)
        ->get(route('penerimaan-aset.show', [$ba2->id, 'status' => 'draft']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Penerimaan/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('penerimaan-aset.show', [$ba1->id, 'status' => 'draft']))
            ->where('navigation.next.label', '#BA-001')
            ->where('navigation.backUrl', route('penerimaan-aset.index', ['status' => 'draft']))
        );
});

it('provides navigation on AssetMutations/Show including fallback when status leaves pending filter', function () {
    $m1 = AssetMutation::create([
        'nomor_mutasi' => 'MUT-001',
        'jenis_mutasi' => MutationType::Internal,
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-02-01',
        'status' => MutationStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $m2 = AssetMutation::create([
        'nomor_mutasi' => 'MUT-002',
        'jenis_mutasi' => MutationType::Internal,
        'origin_unit_id' => $this->kelA->id,
        'destination_unit_id' => $this->kelA->id,
        'tanggal_mutasi' => '2026-02-05',
        'status' => MutationStatus::Approved,
        'created_by' => $this->adminA->id,
    ]);

    // Opening an already-approved mutation with stale ?status=pending falls back cleanly to unfiltered default
    $this->actingAs($this->adminA)
        ->get(route('asset-mutations.show', [$m2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetMutations/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('asset-mutations.show', $m1->id))
            ->where('navigation.next.label', '#MUT-001')
            ->where('navigation.backUrl', route('asset-mutations.index', ['status' => 'pending']))
        );
});

it('provides navigation on AssetRequests/Show and AssetReports/Show', function () {
    $req1 = AssetRequest::create([
        'nomor_permohonan' => 'REQ-001',
        'jenis' => AssetRequestType::Unit,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'jumlah' => 2,
        'keterangan' => 'Butuh kursi',
        'status' => AssetRequestStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $req2 = AssetRequest::create([
        'nomor_permohonan' => 'REQ-002',
        'jenis' => AssetRequestType::Unit,
        'unit_id' => $this->kelA->id,
        'category_id' => $this->subCat->id,
        'jumlah' => 1,
        'keterangan' => 'Butuh printer',
        'status' => AssetRequestStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);

    // Default sort is id desc: req2 (1), req1 (2)
    $this->actingAs($this->adminA)
        ->get(route('asset-requests.show', [$req2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetRequests/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.next.url', route('asset-requests.show', [$req1->id, 'status' => 'pending']))
            ->where('navigation.next.label', '#REQ-001')
            ->where('navigation.backUrl', route('asset-requests.index', ['status' => 'pending']))
        );

    $asset = Asset::factory()->create(['unit_id' => $this->kelA->id, 'category_id' => $this->subCat->id, 'kode_barang' => '1.3.2.05.02.09.001', 'nomor_register' => 1]);
    $rep1 = AssetReport::create([
        'nomor_laporan' => 'LAP-001',
        'asset_id' => $asset->id,
        'unit_id' => $this->kelA->id,
        'jenis' => AssetReportType::Rusak,
        'kondisi_baru' => Kondisi::RusakRingan,
        'tanggal_kejadian' => '2026-03-01',
        'kronologi' => 'Rusak ringan',
        'status' => AssetReportStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);
    $rep2 = AssetReport::create([
        'nomor_laporan' => 'LAP-002',
        'asset_id' => $asset->id,
        'unit_id' => $this->kelA->id,
        'jenis' => AssetReportType::Hilang,
        'kondisi_baru' => Kondisi::Hilang,
        'tanggal_kejadian' => '2026-03-05',
        'kronologi' => 'Hilang',
        'status' => AssetReportStatus::Pending,
        'created_by' => $this->adminA->id,
    ]);

    $this->actingAs($this->adminA)
        ->get(route('asset-reports.show', [$rep2->id, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AssetReports/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.next.url', route('asset-reports.show', [$rep1->id, 'status' => 'pending']))
            ->where('navigation.next.label', '#LAP-001')
            ->where('navigation.backUrl', route('asset-reports.index', ['status' => 'pending']))
        );
});

it('provides filter-aware and unit-scoped navigation on Pegawai/Show with per_page 12 default', function () {
    $p1 = Pegawai::create([
        'nama' => 'Andi Pratama',
        'nip' => '199001012020011001',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelA->id,
    ]);
    $p2 = Pegawai::create([
        'nama' => 'Budi Santoso',
        'nip' => '199102022020011002',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelA->id,
    ]);
    Pegawai::create([
        'nama' => 'Citra Dewi',
        'nip' => '199203032020012003',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pppk',
        'unit_id' => $this->kelA->id,
    ]);
    // Foreign unit pegawai must never appear
    Pegawai::create([
        'nama' => 'Aisyah Kelurahan Lain',
        'nip' => '199304042020012004',
        'jabatan' => 'Staf',
        'status_kepegawaian' => 'pns',
        'unit_id' => $this->kelB->id,
    ]);

    $this->actingAs($this->adminA)
        ->get(route('pegawais.show', [$p1->id, 'status' => 'pns', 'per_page' => 12]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Pegawai/Show')
            ->where('navigation.position', 1)
            ->where('navigation.total', 2)
            ->where('navigation.prev', null)
            ->where('navigation.next.url', route('pegawais.show', [$p2->id, 'status' => 'pns']))
            ->where('navigation.next.label', 'Budi Santoso')
            ->where('navigation.backUrl', route('pegawais.index', ['status' => 'pns']))
        );
});
