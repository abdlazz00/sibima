<?php

use App\Models\Asset;
use App\Support\RecordNavigator;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->kec = makeKecamatan();
});

it('resolves first, middle, last, and single record navigation with tooltips and clean urls', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'A.C. Split', 'kode_barang' => '1.3.2.05.01.01.001', 'nomor_register' => 1]);
    $a2 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Komputer PC', 'kode_barang' => '1.3.2.05.01.01.002', 'nomor_register' => 1]);
    $a3 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Meja Kerja', 'kode_barang' => '1.3.2.05.01.01.003', 'nomor_register' => 1]);

    $makeQuery = fn () => Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    $first = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a1->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($first['prev'])->toBeNull()
        ->and($first['next'])->toBe(['url' => route('assets.show', $a2->id), 'label' => 'Komputer PC'])
        ->and($first['position'])->toBe(1)
        ->and($first['total'])->toBe(3)
        ->and($first['backUrl'])->toBe(route('assets.index'));

    $middle = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a2->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($middle['prev'])->toBe(['url' => route('assets.show', $a1->id), 'label' => 'A.C. Split'])
        ->and($middle['next'])->toBe(['url' => route('assets.show', $a3->id), 'label' => 'Meja Kerja'])
        ->and($middle['position'])->toBe(2)
        ->and($middle['total'])->toBe(3);

    $last = RecordNavigator::resolve($makeQuery(), $makeQuery(), $a3->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($last['prev'])->toBe(['url' => route('assets.show', $a2->id), 'label' => 'Komputer PC'])
        ->and($last['next'])->toBeNull()
        ->and($last['position'])->toBe(3)
        ->and($last['total'])->toBe(3);

    $singleQuery = fn () => Asset::query()->whereKey($a1->id)->orderBy('id');
    $single = RecordNavigator::resolve($singleQuery(), $singleQuery(), $a1->id, 'assets.show', 'assets.index', [], 'nama_aset');
    expect($single['prev'])->toBeNull()
        ->and($single['next'])->toBeNull()
        ->and($single['position'])->toBe(1)
        ->and($single['total'])->toBe(1);
});

it('preserves active filters, applies label prefix, and computes cross-page backUrl', function () {
    $assets = collect();
    for ($i = 1; $i <= 18; $i++) {
        $assets->push(Asset::factory()->create([
            'unit_id' => $this->kec->id,
            'nama_aset' => sprintf('Barang %02d', $i),
            'kode_barang' => sprintf('1.3.2.05.01.02.%03d', $i),
            'nomor_register' => 1,
            'kondisi' => 'baik',
        ]));
    }

    $target = $assets[16]; // position 17 (page 2 with per_page 15)
    $filtered = Asset::query()->where('unit_id', $this->kec->id)->where('kondisi', 'baik')->orderBy('nama_aset')->orderBy('id');
    $fallback = Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    $nav = RecordNavigator::resolve(
        $filtered,
        $fallback,
        $target->id,
        'assets.show',
        'assets.index',
        ['kondisi' => 'baik', 'per_page' => '15'],
        'nama_aset',
        '#',
        perPage: 15,
        defaultPerPage: 15,
    );

    expect($nav['position'])->toBe(17)
        ->and($nav['total'])->toBe(18)
        ->and($nav['prev'])->toBe([
            'url' => route('assets.show', [$assets[15]->id, 'kondisi' => 'baik']),
            'label' => '#Barang 16',
        ])
        ->and($nav['next'])->toBe([
            'url' => route('assets.show', [$assets[17]->id, 'kondisi' => 'baik']),
            'label' => '#Barang 18',
        ])
        ->and($nav['backUrl'])->toBe(route('assets.index', ['kondisi' => 'baik', 'page' => 2]));
});

it('falls back to unfiltered scope when current record no longer matches active filter while keeping filtered backUrl', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset A', 'kondisi' => 'baik', 'kode_barang' => '1.3.2.05.01.03.001', 'nomor_register' => 1]);
    $a2 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset B', 'kondisi' => 'rusak_berat', 'kode_barang' => '1.3.2.05.01.03.002', 'nomor_register' => 1]);

    $filtered = Asset::query()->where('unit_id', $this->kec->id)->where('kondisi', 'rusak_berat')->orderBy('nama_aset')->orderBy('id');
    $fallback = Asset::query()->where('unit_id', $this->kec->id)->orderBy('nama_aset')->orderBy('id');

    // $a1 is 'baik', so it is absent from the 'rusak_berat' filter.
    $nav = RecordNavigator::resolve(
        $filtered,
        $fallback,
        $a1->id,
        'assets.show',
        'assets.index',
        ['kondisi' => 'rusak_berat'],
        'nama_aset',
    );

    expect($nav['position'])->toBe(1)
        ->and($nav['total'])->toBe(2)
        ->and($nav['prev'])->toBeNull()
        ->and($nav['next'])->toBe([
            'url' => route('assets.show', $a2->id),
            'label' => 'Aset B',
        ])
        ->and($nav['backUrl'])->toBe(route('assets.index', ['kondisi' => 'rusak_berat']));
});

it('returns empty navigation safely when current record is not present even in fallback query', function () {
    $a1 = Asset::factory()->create(['unit_id' => $this->kec->id, 'nama_aset' => 'Aset A', 'kode_barang' => '1.3.2.05.01.04.001', 'nomor_register' => 1]);
    $emptyQuery = fn () => Asset::query()->whereRaw('1 = 0');

    $nav = RecordNavigator::resolve($emptyQuery(), $emptyQuery(), $a1->id, 'assets.show', 'assets.index', ['kondisi' => 'baik'], 'nama_aset');

    expect($nav)->toBe([
        'prev' => null,
        'next' => null,
        'position' => 0,
        'total' => 0,
        'backUrl' => route('assets.index', ['kondisi' => 'baik']),
    ]);
});

it('extracts only whitelisted scalar non-default query parameters', function () {
    $request = Request::create('/assets/1', 'GET', [
        'search' => 'laptop',
        'kondisi' => '',
        'unit_id' => 'all',
        'per_page' => '15',
        'page' => '3',
        'evil' => 'drop-table',
        'nested' => ['a' => 'b'],
    ]);

    expect(RecordNavigator::extractQuery($request, ['search', 'kondisi', 'unit_id', 'per_page'], defaultPerPage: 15))
        ->toBe(['search' => 'laptop']);

    $customPerPageRequest = Request::create('/assets/1', 'GET', [
        'per_page' => '25',
        'urut' => 'nilai_desc',
    ]);

    expect(RecordNavigator::extractQuery($customPerPageRequest, ['urut', 'per_page'], defaultPerPage: 15))
        ->toBe(['urut' => 'nilai_desc', 'per_page' => '25']);
});
