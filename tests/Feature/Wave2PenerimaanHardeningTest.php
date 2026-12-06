<?php

use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\BeritaAcaraPenerimaan;
use App\Services\PenerimaanAsetEffect;
use App\Services\ThumbnailService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
    (new WorkflowDefinitionSeeder)->run();
    $this->kec = makeKecamatan();
    $this->adminKec = userWithRole('admin_kecamatan', $this->kec);
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
});

function w2BaPayload(int $categoryId, array $overrides = []): array
{
    return array_merge([
        'no_berita_acara' => 'BA/W2/001',
        'tanggal_penerimaan' => now()->toDateString(),
        'no_kontrak_spk' => 'SPK/W2/001',
        'status' => 'draft',
        'items' => [[
            'nama_aset' => 'Meja Kerja',
            'category_id' => $categoryId,
            'jumlah_unit' => 1,
            'nilai_per_unit' => 500000,
            'kondisi_awal' => 'baik',
        ]],
    ], $overrides);
}

it('rejects hilang kondisi_awal, oversized jumlah_unit, total units > 1000, overflow nilai, long no_berita_acara, and >10 dokumen', function () {
    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'items' => [[
                'nama_aset' => 'Meja', 'category_id' => $this->sub->id, 'jumlah_unit' => 1,
                'nilai_per_unit' => 100000, 'kondisi_awal' => 'hilang',
            ]],
        ]))
        ->assertSessionHasErrors('items.0.kondisi_awal');

    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'items' => [[
                'nama_aset' => 'Meja', 'category_id' => $this->sub->id, 'jumlah_unit' => 501,
                'nilai_per_unit' => 100000, 'kondisi_awal' => 'baik',
            ]],
        ]))
        ->assertSessionHasErrors('items.0.jumlah_unit');

    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'items' => [
                ['nama_aset' => 'A', 'category_id' => $this->sub->id, 'jumlah_unit' => 400, 'nilai_per_unit' => 1000, 'kondisi_awal' => 'baik'],
                ['nama_aset' => 'B', 'category_id' => $this->sub->id, 'jumlah_unit' => 400, 'nilai_per_unit' => 1000, 'kondisi_awal' => 'baik'],
                ['nama_aset' => 'C', 'category_id' => $this->sub->id, 'jumlah_unit' => 201, 'nilai_per_unit' => 1000, 'kondisi_awal' => 'baik'],
            ],
        ]))
        ->assertSessionHasErrors('items');

    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'items' => [[
                'nama_aset' => 'Meja', 'category_id' => $this->sub->id, 'jumlah_unit' => 1,
                'nilai_per_unit' => 10000000000000, 'kondisi_awal' => 'baik',
            ]],
        ]))
        ->assertSessionHasErrors('items.0.nilai_per_unit');

    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'no_berita_acara' => str_repeat('A', 91),
        ]))
        ->assertSessionHasErrors('no_berita_acara');

    $docs = array_map(fn ($i) => UploadedFile::fake()->image("doc{$i}.jpg"), range(1, 11));
    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, ['dokumen' => $docs]))
        ->assertSessionHasErrors('dokumen');
});

it('excludes hilang from create form kondisiOptions and eager-loads photos on show', function () {
    $this->actingAs($this->adminKec)
        ->get(route('penerimaan-aset.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kondisiOptions', fn ($opts) => collect($opts)->pluck('value')->all() === ['baik', 'rusak_ringan', 'rusak_berat']));

    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'dokumen' => [UploadedFile::fake()->image('ba.jpg', 200, 200)],
        ]))
        ->assertRedirect();

    $ba = BeritaAcaraPenerimaan::firstOrFail();

    $this->actingAs($this->adminKec)
        ->get(route('penerimaan-aset.show', $ba))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('beritaAcara.photos', 1));
});

it('skips pre-existing assets.no_dokumen collisions during PenerimaanAsetEffect::apply (DDR-09)', function () {
    Asset::factory()->create([
        'unit_id' => $this->kec->id,
        'category_id' => $this->sub->id,
        'no_dokumen' => 'BA/COL/001-001',
    ]);

    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/COL/001',
        'tanggal_penerimaan' => now()->toDateString(),
        'no_kontrak_spk' => 'SPK/COL/1',
        'unit_id' => $this->kec->id,
        'created_by' => $this->adminKec->id,
        'status' => 'submitted',
    ]);
    $ba->items()->create([
        'nama_aset' => 'Kursi Rapat',
        'category_id' => $this->sub->id,
        'jumlah_unit' => 2,
        'nilai_per_unit' => 250000,
        'kondisi_awal' => Kondisi::Baik,
    ]);

    app(PenerimaanAsetEffect::class)->apply($ba->fresh());

    $createdDocs = Asset::where('nama_aset', 'Kursi Rapat')->orderBy('id')->pluck('no_dokumen')->all();
    expect($createdDocs)->toBe(['BA/COL/001-002', 'BA/COL/001-003']);
});

it('deletes attachment file and its thumbnail when destroying a draft Berita Acara', function () {
    $this->actingAs($this->adminKec)
        ->post(route('penerimaan-aset.store'), w2BaPayload($this->sub->id, [
            'no_berita_acara' => 'BA/DELTHUMB/001',
            'dokumen' => [UploadedFile::fake()->image('lampiran.jpg', 200, 200)],
        ]))
        ->assertRedirect();

    $ba = BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/DELTHUMB/001')->firstOrFail();
    $photo = $ba->photos()->firstOrFail();
    $thumbUrl = $photo->thumbnail_url;
    expect($thumbUrl)->toContain('thumbs/96x96/');

    $thumbPath = ltrim(str_replace('/storage/', '', $thumbUrl), '/');
    Storage::disk('public')->assertExists($photo->path);
    Storage::disk('public')->assertExists($thumbPath);

    $this->actingAs($this->adminKec)
        ->delete(route('penerimaan-aset.destroy', $ba))
        ->assertRedirect(route('penerimaan-aset.index'));

    Storage::disk('public')->assertMissing($photo->path);
    Storage::disk('public')->assertMissing($thumbPath);
});
