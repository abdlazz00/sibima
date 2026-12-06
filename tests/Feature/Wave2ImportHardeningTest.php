<?php

use App\Imports\AsetImporter;
use App\Imports\KategoriImporter;
use App\Imports\PegawaiImporter;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\ImportBatch;
use App\Services\ImportService;
use App\Support\ExcelRows;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function w2PegawaiFile(array $units): UploadedFile
{
    $rows = array_map(
        fn ($i, $unit) => ["Pegawai {$i}", null, null, 'Staf', 'PNS', $unit, null, null],
        array_keys($units), $units,
    );

    return impXlsx((new PegawaiImporter)->headers(), $rows);
}

function w2Aset(array $o = []): array
{
    return array_merge([
        'Kode Barang' => '1.3.2.05.02.04.004', 'No. Register' => 7, 'Nama Aset' => 'Meja Kerja',
        'Kategori' => 'ALAT KANTOR', 'Subkategori' => 'MEJA', 'Merk/Tipe' => null,
        'Tanggal Perolehan' => '14-06-2023', 'Sumber Perolehan' => null,
        'Harga Perolehan' => 1000, 'Nilai Buku' => 800, 'Kondisi' => 'Baik',
        'Unit' => 'Kelurahan A', 'Penanggung Jawab' => null, 'No. Dokumen' => null, 'Keterangan' => null,
    ], $o);
}

beforeEach(function () {
    Storage::fake('local');
    $this->kec = makeKecamatan();
    $this->kelA = makeKelurahan($this->kec, 'Kelurahan A');
    $this->kelB = makeKelurahan($this->kec, 'Kelurahan B');
    $this->kasubag = userWithRole('kasubag');
    $this->service = app(ImportService::class);
    $this->alat = AssetCategory::create(['name' => 'ALAT KANTOR']);
    $this->meja = AssetCategory::create(['name' => 'MEJA', 'parent_id' => $this->alat->id]);
});

it('writes commit-phase failures back to the results file so preview and error report match', function () {
    $batch = $this->service->upload('pegawai', w2PegawaiFile(['Kelurahan A', 'Kelurahan A']), $this->kasubag);
    expect($batch->refresh()->jumlah_baru)->toBe(2);

    $this->kelA->update(['name' => 'Kelurahan Z']);
    $this->service->confirm($batch);
    $batch->refresh();

    expect($batch->status)->toBe(ImportBatch::SELESAI)
        ->and($batch->jumlah_error)->toBe(2)
        ->and($this->service->preview($batch)['errors'])->toHaveCount(2);

    $sheet = $this->service->errorReport($batch)->getActiveSheet();
    expect($sheet->getHighestRow())->toBe(3);
});

it('deletes the raw upload after validation and cleans aged finished batches without touching running ones', function () {
    $batch = $this->service->upload('pegawai', w2PegawaiFile(['Kelurahan A']), $this->kasubag)->refresh();

    expect(Storage::disk('local')->exists($batch->path))->toBeFalse()
        ->and(Storage::disk('local')->exists($batch->path_hasil))->toBeTrue();

    $this->service->confirm($batch);
    $batch->refresh();
    $running = $this->service->upload('pegawai', w2PegawaiFile(['Kelurahan B']), $this->kasubag)->refresh();
    $running->forceFill(['status' => ImportBatch::MEMPROSES, 'created_at' => now()->subDays(30)])->save();
    $batch->forceFill(['created_at' => now()->subDays(30)])->save();
    $finishedFile = $batch->path_hasil;

    expect($this->service->prune())->toBe(0)
        ->and(Storage::disk('local')->exists($finishedFile))->toBeFalse()
        ->and($batch->refresh()->path_hasil)->toBeNull()
        ->and($batch->status)->toBe(ImportBatch::SELESAI)
        ->and(Storage::disk('local')->exists($running->path_hasil))->toBeTrue();
});

it('fails a batch whose uploader lost the permission or is inactive', function () {
    $batch = $this->service->upload('pegawai', w2PegawaiFile(['Kelurahan A']), $this->kasubag);
    $this->service->confirm($batch);
    expect($batch->refresh()->status)->toBe(ImportBatch::SELESAI);

    $inactive = userWithRole('kasubag');
    $inactive->update(['is_active' => false]);
    $second = $this->service->upload('pegawai', w2PegawaiFile(['Kelurahan B']), $inactive)->refresh();

    expect($second->status)->toBe(ImportBatch::GAGAL);
});

it('does not reveal assets of other units: scope is checked before the duplicate check', function () {
    Asset::factory()->create(['unit_id' => $this->kelB->id, 'category_id' => $this->meja->id, 'kode_barang' => '1.3.2.05.02.04.004', 'nomor_register' => 7]);
    $importer = app(AsetImporter::class);
    $importer->begin(userWithRole('admin_kelurahan', $this->kelA));

    $result = $importer->validate(w2Aset(['Unit' => 'Kelurahan B']));

    expect($result->status)->toBe('error')->and($result->errors[0]['kolom'])->toBe('Unit');
});

it('turns odd dates and oversized registers into row errors', function (mixed $date) {
    $importer = app(AsetImporter::class);
    $importer->begin($this->kasubag);

    $result = $importer->validate(w2Aset(['Tanggal Perolehan' => $date]));

    expect($result->status)->toBe('error')->and($result->errors[0]['kolom'])->toBe('Tanggal Perolehan');
})->with([99999999999, 0.5, 2023, -5, INF]);

it('rejects a no. register above the unsigned int range', function () {
    $importer = app(AsetImporter::class);
    $importer->begin($this->kasubag);

    expect($importer->validate(w2Aset(['No. Register' => '4294967296']))->status)->toBe('error');
});

it('treats an explicit register that collides with an auto-numbered earlier row as duplicate in the preview', function () {
    $importer = app(AsetImporter::class);
    $importer->begin($this->kasubag);

    $first = $importer->validate(w2Aset(['No. Register' => null]));
    $second = $importer->validate(w2Aset(['No. Register' => 1, 'No. Dokumen' => 'D2']));
    $third = $importer->validate(w2Aset(['No. Register' => null, 'No. Dokumen' => 'D3']));

    expect($first->status)->toBe('baru')
        ->and($second->status)->toBe('duplikat')
        ->and($third->status)->toBe('baru');
});

it('marks a parent-only category row after its first child as duplicate during preview', function () {
    $importer = app(KategoriImporter::class);
    $importer->begin($this->kasubag);

    $child = $importer->validate(['Kategori' => 'ELEKTRONIK', 'Subkategori' => 'LAPTOP']);
    $parent = $importer->validate(['Kategori' => 'ELEKTRONIK', 'Subkategori' => '']);

    expect($child->status)->toBe('baru')->and($parent->status)->toBe('duplikat');
});

it('rejects a malformed dinas email on pegawai', function () {
    $importer = app(PegawaiImporter::class);
    $importer->begin($this->kasubag);
    $row = ['Nama' => 'Budi', 'Jabatan' => 'Staf', 'Status Kepegawaian' => 'PNS', 'Unit' => 'Kelurahan A'];

    expect($importer->validate($row + ['Email Dinas' => 'bukan-email'])->errors[0]['kolom'])->toBe('Email Dinas')
        ->and($importer->validate($row + ['Email Dinas' => 'budi@batam.go.id'])->status)->toBe('baru');
});

it('reads formula cells as raw text instead of evaluating them', function () {
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->setCellValue('A1', 'Nama');
    $sheet->setCellValue('A2', '=1+1');
    $sheet->setCellValue('A3', '=NOSUCHFUNCTION(1)');
    $path = tempnam(sys_get_temp_dir(), 'f').'.xlsx';
    (new Xlsx($book))->save($path);

    $rows = iterator_to_array(ExcelRows::chunks($path, ['Nama'], 10), false)[0];
    unlink($path);

    expect($rows[2]['Nama'])->toBe('=1+1')->and($rows[3]['Nama'])->toBe('=NOSUCHFUNCTION(1)');
});

it('opens a requested batch even when it is older than the latest 20', function () {
    $kasubag = userWithRole('kasubag');
    $old = ImportBatch::create(['modul' => 'kategori', 'user_id' => $kasubag->id, 'nama_berkas' => 'lama.xlsx', 'path' => 'imports/x.xlsx', 'status' => ImportBatch::SELESAI]);
    foreach (range(1, 21) as $i) {
        ImportBatch::create(['modul' => 'kategori', 'user_id' => $kasubag->id, 'nama_berkas' => "b{$i}.xlsx", 'path' => 'imports/x.xlsx', 'status' => ImportBatch::SELESAI]);
    }

    $this->actingAs($kasubag)->get(route('import.show', ['modul' => 'kategori', 'batch' => $old->id]))
        ->assertInertia(fn ($page) => $page->where('batch.id', $old->id));
});

it('answers 404 for the error report of a batch whose results file is gone', function () {
    $kasubag = userWithRole('kasubag');
    $batch = ImportBatch::create(['modul' => 'kategori', 'user_id' => $kasubag->id, 'nama_berkas' => 'a.xlsx', 'path' => 'imports/x.xlsx', 'status' => ImportBatch::SELESAI]);

    $this->actingAs($kasubag)->get(route('import.errors', ['modul' => 'kategori', 'batch' => $batch->id]))->assertNotFound();
});
