<?php

use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\ImportBatch;
use App\Models\Pegawai;
use App\Services\AssetMutationEffect;
use App\Services\AssetMutationService;
use App\Services\AssetService;
use App\Services\ImportService;
use App\Services\ThumbnailService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** ThumbnailService yang gagal pada pemanggilan ke-2, untuk mensimulasikan kegagalan di tengah loop unggah. */
function failingSecondThumbnail(): ThumbnailService
{
    return new class extends ThumbnailService
    {
        private int $calls = 0;

        public function generate(string $originalPath, int $width = self::DEFAULT_SIZE, int $height = self::DEFAULT_SIZE): ?string
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('thumbnail gagal');
            }

            return parent::generate($originalPath, $width, $height);
        }
    };
}

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
});

it('removes already stored asset photos when saving a later photo fails', function () {
    app()->instance(ThumbnailService::class, failingSecondThumbnail());

    expect(fn () => app(AssetService::class)->create([
        'kode_barang' => '1.3.2.05.01', 'nama_aset' => 'Meja', 'category_id' => $this->sub->id,
        'tanggal_perolehan' => '2024-01-01', 'nilai_perolehan' => 1000, 'nilai_buku' => 900, 'kondisi' => Kondisi::Baik->value,
    ], [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')], $this->adminKec))
        ->toThrow(RuntimeException::class);

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Asset::count())->toBe(0);
});

it('removes already stored berita acara documents when saving a later document fails', function () {
    app()->instance(ThumbnailService::class, failingSecondThumbnail());

    $this->withoutExceptionHandling()->actingAs($this->adminKec);

    expect(fn () => $this->post(route('penerimaan-aset.store'), [
        'no_berita_acara' => 'BA/RV/001', 'tanggal_penerimaan' => now()->toDateString(), 'no_kontrak_spk' => 'SPK/1', 'status' => 'draft',
        'items' => [['nama_aset' => 'Meja', 'category_id' => $this->sub->id, 'jumlah_unit' => 1, 'nilai_per_unit' => 1000, 'kondisi_awal' => 'baik']],
        'dokumen' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
    ]))->toThrow(RuntimeException::class);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('prunes the leftover files of old failed batches even without a results file', function () {
    Storage::disk('local')->put('imports/raw.xlsx', 'x');
    $batch = ImportBatch::create([
        'modul' => 'kategori', 'user_id' => $this->adminKec->id, 'nama_berkas' => 'a.xlsx', 'path' => 'imports/raw.xlsx',
        'path_hasil' => null, 'status' => ImportBatch::GAGAL,
    ]);
    $batch->forceFill(['created_at' => now()->subDays(30), 'path_hasil' => null])->save();
    $tmp = 'imports/'.$batch->id.'-hasil.jsonl.tmp';
    Storage::disk('local')->put($tmp, 'x');

    app(ImportService::class)->prune();

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($batch->refresh()->status)->toBe(ImportBatch::GAGAL);
});

it('names the original holder from the submitted item in the pengembalian history', function () {
    $holder = Pegawai::factory()->create(['unit_id' => $this->kec->id, 'nama' => 'Pak Budi']);
    $asset = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id, 'current_holder_id' => $holder->id]);

    $mutation = app(AssetMutationService::class)->submit([
        'nomor_mutasi' => 'MUT/RV/002', 'jenis_mutasi' => 'pengembalian', 'origin_unit_id' => $this->kec->id,
        'destination_unit_id' => $this->kec->id, 'tanggal_mutasi' => now()->toDateString(), 'keterangan' => 'Pensiun',
    ], [['asset_id' => $asset->id]], $this->adminKec);

    app(AssetMutationEffect::class)->apply($mutation->fresh());

    expect($asset->histories()->latest('id')->firstOrFail()->keterangan)->toContain('Dikembalikan oleh Pak Budi');
});
