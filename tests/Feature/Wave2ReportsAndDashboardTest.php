<?php

use App\Models\ApprovalRequest;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use App\Models\WorkflowDefinition;
use App\Services\AssetRecapWorkbook;
use App\Services\AssetReportExcel;
use App\Services\DashboardService;
use App\Services\ReportQuery;
use App\Support\TabularExcel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

function w2Load($response): Spreadsheet
{
    ob_start();
    $response->sendContent();
    $content = ob_get_clean();

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $content);
    $book = IOFactory::load($path);
    unlink($path);

    return $book;
}

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan A');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan B');
    $this->camat = userWithRole('camat', $this->kec);
    $this->parent = AssetCategory::create(['name' => 'PERALATAN']);
    $this->sub = AssetCategory::create(['name' => 'PRINTER', 'parent_id' => $this->parent->id]);
});

it('deduplicates asset values per asset in the rusak-hilang excel and shows the main category', function () {
    $asset = Asset::factory()->create([
        'unit_id' => $this->kec->id, 'category_id' => $this->sub->id,
        'nilai_perolehan' => 1000, 'nilai_buku' => 400,
    ]);
    foreach (['rusak_ringan' => 'approved', 'rusak_berat' => 'approved'] as $kondisi => $status) {
        AssetReport::factory()->create([
            'asset_id' => $asset->id, 'unit_id' => $this->kec->id,
            'kondisi_baru' => $kondisi, 'status' => $status,
        ]);
    }

    $query = (new ReportQuery($this->camat))->build('rusak-hilang', []);
    $sheet = w2Load(app(AssetReportExcel::class)->download($query, [], $this->camat))->getActiveSheet();
    $rows = $sheet->toArray(null, true, false, false);

    $all = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Total Semua Status');
    $approved = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Total Disetujui');

    expect($all[11])->toEqual(1000)->and($all[12])->toEqual(400)
        ->and($approved[11])->toEqual(1000)->and($approved[12])->toEqual(400)
        ->and($sheet->getCell('G10')->getValue())->toBe('PERALATAN');
});

it('names column B of the asset workbook Kode Kategori and totals from the exported rows', function () {
    Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'nilai_perolehan' => 700, 'nilai_buku' => 300]);
    Asset::factory()->create(['unit_id' => $this->kelA->id, 'category_id' => $this->sub->id, 'nilai_perolehan' => 200, 'nilai_buku' => 100]);

    $query = (new ReportQuery($this->camat))->build('aset', []);
    $rows = w2Load(app(AssetRecapWorkbook::class)->download($query, [], $this->camat))->getSheetByName('Daftar Aset')->toArray(null, true, false, false);
    $total = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'TOTAL');

    expect($rows[8][1])->toBe('Kode Kategori')
        ->and($total[11])->toEqual(900)->and($total[12])->toEqual(400);
});

it('quote-prefixes formula-like text in read-only reports without altering the value, and keeps round-trip exports literal', function () {
    Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'nama_aset' => '@cmd', 'merk_type' => null]);

    $query = (new ReportQuery($this->camat))->build('aset', []);
    $sheet = w2Load(app(AssetRecapWorkbook::class)->download($query, [], $this->camat))->getSheetByName('Daftar Aset');

    expect($sheet->getCell('E10')->getValue())->toBe('@cmd')
        ->and($sheet->getStyle('E10')->getQuotePrefix())->toBeTrue()
        ->and($sheet->getCell('H10')->getValue())->toBe('-')
        ->and($sheet->getStyle('H10')->getQuotePrefix())->toBeFalse();

    $book = w2Load(TabularExcel::download(TabularExcel::build(['Telepon', 'Nama'], [['+62812', 'Budi']]), 'x.xlsx'))->getActiveSheet();

    expect($book->getCell('A2')->getValue())->toBe('+62812')
        ->and($book->getStyle('A2')->getQuotePrefix())->toBeTrue()
        ->and($book->getStyle('B2')->getQuotePrefix())->toBeFalse();
});

it('rejects out-of-scope units and the baik condition on laporan rusak-hilang', function () {
    $other = makeKecamatan('Kecamatan Lain');
    $adminKel = userWithRole('admin_kelurahan', $this->kelA);

    $this->actingAs($adminKel)->get('/laporan-rusak-hilang?unit_id='.$this->kelB->id)->assertSessionHasErrors('unit_id');
    $this->actingAs($this->camat)->get('/laporan-rusak-hilang?unit_id='.$other->id)->assertSessionHasErrors('unit_id');
    $this->actingAs($this->camat)->get('/laporan-rusak-hilang?kondisi=baik')->assertSessionHasErrors('kondisi');
    $this->actingAs($this->camat)->get('/laporan-rusak-hilang?kondisi=hilang&unit_id='.$this->kelA->id)->assertSessionHasNoErrors();
});

it('exposes the approval step label as langkah in riwayat_persetujuan', function () {
    $wf = WorkflowDefinition::firstOrCreate(['code' => 'lapor_rusak_hilang'], ['name' => 'Lapor Rusak/Hilang']);
    $asset = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id]);
    $report = AssetReport::factory()->create(['asset_id' => $asset->id, 'unit_id' => $this->kec->id, 'status' => 'approved']);
    $request = ApprovalRequest::create([
        'approvable_type' => $report->getMorphClass(), 'approvable_id' => $report->id,
        'workflow_definition_id' => $wf->id, 'current_step' => 1, 'status' => 'approved', 'created_by' => $this->camat->id,
    ]);
    $request->steps()->create(['step_order' => 1, 'label' => 'Persetujuan Camat', 'approver_type' => 'atasan_unit', 'unit_scope' => 'subject']);
    $request->actions()->create(['step_order' => 1, 'user_id' => $this->camat->id, 'action' => 'approve']);

    $this->actingAs($this->camat)->get('/laporan-rusak-hilang')
        ->assertInertia(fn ($page) => $page->where('reports.data.0.detail.riwayat_persetujuan.0.langkah', 'Persetujuan Camat'));
});

it('zeroes dashboard queues for users without the matching permissions and honours the unit filter', function () {
    AssetReport::factory()->create(['asset_id' => Asset::factory()->create(['unit_id' => $this->kelA->id, 'category_id' => $this->sub->id])->id, 'unit_id' => $this->kelA->id, 'status' => 'pending']);
    AssetReport::factory()->create(['asset_id' => Asset::factory()->create(['unit_id' => $this->kelB->id, 'category_id' => $this->sub->id])->id, 'unit_id' => $this->kelB->id, 'status' => 'pending']);
    AssetMutation::create([
        'nomor_mutasi' => 'M1', 'jenis_mutasi' => 'kec_ke_kel', 'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kelA->id, 'tanggal_mutasi' => '2026-10-01', 'status' => 'pending', 'created_by' => $this->camat->id,
    ]);
    AssetRequest::factory()->create([
        'status' => 'approved', 'unit_id' => $this->kelA->id,
        'pegawai_id' => Pegawai::factory()->create(['unit_id' => $this->kelA->id])->id,
    ]);

    $service = app(DashboardService::class);

    $all = $service->for($this->camat)['antrean'];
    $filtered = $service->for($this->camat, $this->kelB->id)['antrean'];
    expect($all['laporan_pending'])->toBe(2)
        ->and($filtered['laporan_pending'])->toBe(1)
        ->and($filtered['mutasi_pending'])->toBe(0);

    $bare = $service->for(userWithRole('pegawai', $this->kelA))['antrean'];
    expect($bare)->toBe(['persetujuan_menunggu' => 0, 'permohonan_menunggu_pemenuhan' => 0, 'laporan_pending' => 0, 'mutasi_pending' => 0]);
});
