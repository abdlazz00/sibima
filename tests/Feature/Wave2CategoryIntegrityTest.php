<?php

use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetRequest;
use App\Models\BeritaAcaraPenerimaan;

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->kasubag = userWithRole('kasubag');
    $this->parent = AssetCategory::create(['name' => 'PERALATAN']);
    $this->sub = AssetCategory::create(['name' => 'KURSI', 'parent_id' => $this->parent->id, 'code' => '1.3.2.05']);
});

it('refuses to delete an unused-by-assets subcategory referenced by a berita acara item', function () {
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/CAT/001',
        'tanggal_penerimaan' => now()->toDateString(),
        'no_kontrak_spk' => 'SPK/CAT/1',
        'unit_id' => $this->kec->id,
        'created_by' => $this->kasubag->id,
        'status' => 'draft',
    ]);
    $ba->items()->create([
        'nama_aset' => 'Kursi',
        'category_id' => $this->sub->id,
        'jumlah_unit' => 1,
        'nilai_per_unit' => 1000,
        'kondisi_awal' => Kondisi::Baik,
    ]);

    $this->actingAs($this->kasubag)->delete("/asset-categories/{$this->sub->id}")
        ->assertSessionHasErrors('category');

    expect(AssetCategory::find($this->sub->id))->not->toBeNull();
});

it('refuses to delete an unused-by-assets subcategory referenced by an asset request', function () {
    AssetRequest::factory()->create(['category_id' => $this->sub->id]);

    $this->actingAs($this->kasubag)->delete("/asset-categories/{$this->sub->id}")
        ->assertSessionHasErrors('category');

    expect(AssetCategory::find($this->sub->id))->not->toBeNull();
});

it('rejects promoting a used subcategory to a main category over http and in the model', function (string $usage) {
    match ($usage) {
        'asset' => Asset::factory()->create(['category_id' => $this->sub->id, 'unit_id' => $this->kec->id]),
        'request' => AssetRequest::factory()->create(['category_id' => $this->sub->id]),
    };

    $this->actingAs($this->kasubag)
        ->put("/asset-categories/{$this->sub->id}", ['name' => 'KURSI', 'parent_id' => null])
        ->assertSessionHasErrors('parent_id');

    expect($this->sub->fresh()->parent_id)->toBe($this->parent->id);

    $this->sub->parent_id = null;
    expect(fn () => $this->sub->save())->toThrow(InvalidArgumentException::class);
})->with(['asset', 'request']);

it('still allows promoting an unused subcategory', function () {
    $this->actingAs($this->kasubag)
        ->put("/asset-categories/{$this->sub->id}", ['name' => 'KURSI', 'parent_id' => null, 'code' => '1.3.2.05'])
        ->assertSessionHasNoErrors();

    expect($this->sub->fresh()->parent_id)->toBeNull();
});

it('rejects malformed and duplicate category codes', function () {
    $this->actingAs($this->kasubag)
        ->post('/asset-categories', ['name' => 'MEJA', 'parent_id' => $this->parent->id, 'code' => 'ABC-1'])
        ->assertSessionHasErrors('code');

    $this->actingAs($this->kasubag)
        ->post('/asset-categories', ['name' => 'MEJA', 'parent_id' => $this->parent->id, 'code' => '1.3.2.05'])
        ->assertSessionHasErrors('code');

    $this->actingAs($this->kasubag)
        ->post('/asset-categories', ['name' => 'MEJA', 'parent_id' => $this->parent->id, 'code' => '1.3.2.06'])
        ->assertSessionHasNoErrors();
});
