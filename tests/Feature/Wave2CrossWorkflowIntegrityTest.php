<?php

use App\Enums\AssetReportStatus;
use App\Enums\AssetReportType;
use App\Enums\AssetStatus;
use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Services\AssetReportEffect;
use App\Services\AssetReportService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->kel = makeKelurahan($this->kec, 'Kelurahan A');
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
    $this->asset = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'kondisi' => Kondisi::Baik,
        'status' => AssetStatus::Aktif,
    ]);
});

it('omits DalamProses assets from asset-reports.create page (DDR-07)', function () {
    $locked = Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'kondisi' => Kondisi::Baik,
        'status' => AssetStatus::DalamProses,
    ]);

    $this->actingAs($this->adminKec)
        ->get(route('asset-reports.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('assets', fn ($assets) => collect($assets)->pluck('id')->all() === [$this->asset->id]));

    expect($locked->status)->toBe(AssetStatus::DalamProses);
});

it('blocks AssetReportEffect::apply when asset is DalamProses or report is already approved (DDR-07)', function () {
    $report = AssetReport::create([
        'nomor_laporan' => 'LP/2026/0777',
        'asset_id' => $this->asset->id,
        'unit_id' => $this->kec->id,
        'jenis' => AssetReportType::Rusak,
        'kondisi_baru' => Kondisi::RusakRingan,
        'tanggal_kejadian' => now()->toDateString(),
        'kronologi' => 'Rusak ringan',
        'status' => AssetReportStatus::Pending,
        'created_by' => $this->adminKec->id,
    ]);

    $this->asset->update(['status' => AssetStatus::DalamProses]);

    expect(fn () => app(AssetReportEffect::class)->apply($report))
        ->toThrow(InvalidArgumentException::class);

    $this->asset->update(['status' => AssetStatus::Aktif]);
    app(AssetReportEffect::class)->apply($report->fresh());
    expect($report->fresh()->status)->toBe(AssetReportStatus::Approved);

    expect(fn () => app(AssetReportEffect::class)->apply($report->fresh()))
        ->toThrow(InvalidArgumentException::class);
});

it('generates thumbnail for AssetReport uploaded photo', function () {
    $photo = UploadedFile::fake()->image('rusak.jpg', 200, 200);
    $report = app(AssetReportService::class)->create([
        'asset_id' => $this->asset->id,
        'jenis' => 'rusak',
        'kondisi_baru' => 'rusak_ringan',
        'tanggal_kejadian' => now()->toDateString(),
        'kronologi' => 'Layar retak',
    ], [$photo], $this->adminKec);

    $stored = $report->photos()->firstOrFail();
    $thumbUrl = $stored->thumbnail_url;
    expect($thumbUrl)->toContain('thumbs/96x96/');
});

it('rejects pre-1900 and future dates on AssetReport, AssetMutation, and BeritaAcara requests (M3)', function () {
    $this->actingAs($this->adminKec)
        ->post(route('asset-reports.store'), [
            'asset_id' => $this->asset->id,
            'jenis' => 'hilang',
            'tanggal_kejadian' => '0202-05-01',
            'kronologi' => 'Salah ketik tahun',
        ])
        ->assertSessionHasErrors('tanggal_kejadian');

    foreach (['0202-05-01', '2999-01-01'] as $badDate) {
        $this->actingAs($this->adminKec)
            ->post(route('asset-mutations.store'), [
                'nomor_mutasi' => 'MUT/BAD/'.$badDate,
                'jenis_mutasi' => 'kec_ke_kel',
                'origin_unit_id' => $this->kec->id,
                'destination_unit_id' => $this->kel->id,
                'tanggal_mutasi' => $badDate,
                'items' => [['asset_id' => $this->asset->id]],
            ])
            ->assertSessionHasErrors('tanggal_mutasi');

        $this->actingAs($this->adminKec)
            ->post(route('penerimaan-aset.store'), [
                'no_berita_acara' => 'BA/BAD/'.$badDate,
                'tanggal_penerimaan' => $badDate,
                'no_kontrak_spk' => 'SPK/1',
                'status' => 'draft',
                'items' => [[
                    'nama_aset' => 'Meja',
                    'category_id' => $this->sub->id,
                    'jumlah_unit' => 1,
                    'nilai_per_unit' => 100000,
                    'kondisi_awal' => 'baik',
                ]],
            ])
            ->assertSessionHasErrors('tanggal_penerimaan');
    }
});

it('only restores DalamProses assets during AssetMutation release', function () {
    $mutation = AssetMutation::create([
        'nomor_mutasi' => 'MUT/REL/001',
        'jenis_mutasi' => 'kec_ke_kel',
        'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kel->id,
        'tanggal_mutasi' => now()->toDateString(),
        'status' => 'pending',
        'created_by' => $this->adminKec->id,
    ]);
    $this->asset->update(['status' => AssetStatus::DalamProses]);
    $mutation->items()->create(['asset_id' => $this->asset->id]);

    $mutation->onApprovalRejected();

    expect($this->asset->fresh()->status)->toBe(AssetStatus::Aktif);
});
