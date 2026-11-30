<?php

use App\Enums\BeritaAcaraStatus;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\BeritaAcaraPenerimaan;
use App\Services\ApprovalWorkflowService;
use Database\Seeders\WorkflowDefinitionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('kasubag');
    Role::findOrCreate('camat');
    Role::findOrCreate('admin_kecamatan');
    Role::findOrCreate('lurah');
    (new WorkflowDefinitionSeeder)->run();

    $this->kec = makeKecamatan();
    $this->admin = userWithRole('admin_kecamatan', $this->kec);
    $this->kasubag = userWithRole('kasubag');
    $this->category = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.02.04']);
});

it('lets admin kecamatan draft and submit a berita acara with multiple items', function () {
    $payload = [
        'no_berita_acara' => 'BA/010/IX/2025',
        'tanggal_penerimaan' => '2025-09-10',
        'sumber_perolehan' => 'APBD',
        'no_kontrak_spk' => 'SPK/010',
        'vendor' => 'PT Contoh',
        'status' => 'submitted',
        'items' => [
            [
                'nama_aset' => 'AC Split', 'merk_type' => 'Daikin', 'category_id' => $this->category->id,
                'jumlah_unit' => 2, 'nilai_per_unit' => 5000000, 'kondisi_awal' => 'baik',
            ],
        ],
    ];

    $response = $this->actingAs($this->admin)->post('/penerimaan-aset', $payload);

    $ba = BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/010/IX/2025')->firstOrFail();
    $response->assertRedirect(route('penerimaan-aset.show', $ba));
    expect($ba->status->value)->toBe('submitted')
        ->and($ba->approvalRequest)->not->toBeNull()
        ->and($ba->approvalRequest->current_step)->toBe(1);
});

it('does not create an approval request for a draft', function () {
    $payload = [
        'no_berita_acara' => 'BA/011/IX/2025', 'tanggal_penerimaan' => '2025-09-10',
        'no_kontrak_spk' => 'SPK/011', 'status' => 'draft',
        'items' => [[
            'nama_aset' => 'Printer', 'category_id' => $this->category->id,
            'jumlah_unit' => 1, 'nilai_per_unit' => 2000000, 'kondisi_awal' => 'baik',
        ]],
    ];

    $this->actingAs($this->admin)->post('/penerimaan-aset', $payload);

    $ba = BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/011/IX/2025')->firstOrFail();
    expect($ba->approvalRequest)->toBeNull();
});

it('forbids a non admin_kecamatan role from creating a berita acara', function () {
    $lurah = userWithRole('lurah', makeKelurahan($this->kec, 'Kelurahan A'));

    $this->actingAs($lurah)->get('/penerimaan-aset/create')->assertForbidden();
});

it('fails fast at submit time when an item uses a category with no BMD code', function () {
    $noCode = AssetCategory::factory()->subcategory()->create(['code' => null]);

    $payload = [
        'no_berita_acara' => 'BA/012/IX/2025', 'tanggal_penerimaan' => '2025-09-10',
        'no_kontrak_spk' => 'SPK/012', 'status' => 'submitted',
        'items' => [[
            'nama_aset' => 'Printer', 'category_id' => $noCode->id,
            'jumlah_unit' => 1, 'nilai_per_unit' => 2000000, 'kondisi_awal' => 'baik',
        ]],
    ];

    $this->actingAs($this->admin)->from('/penerimaan-aset/create')
        ->post('/penerimaan-aset', $payload)
        ->assertSessionHasErrors('items.0.category_id');

    expect(BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/012/IX/2025')->exists())->toBeFalse();
});

it('allows saving a draft with a category that has no BMD code yet', function () {
    $noCode = AssetCategory::factory()->subcategory()->create(['code' => null]);

    $payload = [
        'no_berita_acara' => 'BA/013/IX/2025', 'tanggal_penerimaan' => '2025-09-10',
        'no_kontrak_spk' => 'SPK/013', 'status' => 'draft',
        'items' => [[
            'nama_aset' => 'Printer', 'category_id' => $noCode->id,
            'jumlah_unit' => 1, 'nilai_per_unit' => 2000000, 'kondisi_awal' => 'baik',
        ]],
    ];

    $this->actingAs($this->admin)->post('/penerimaan-aset', $payload)->assertSessionHasNoErrors();

    expect(BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/013/IX/2025')->exists())->toBeTrue();
});

it('shows kasubag every submitted berita acara regardless of unit, and scopes admin_kecamatan to their own', function () {
    $otherKec = makeKecamatan('Kecamatan Lain');
    $otherAdmin = userWithRole('admin_kecamatan', $otherKec);

    $mine = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/020/IX/2025', 'tanggal_penerimaan' => '2025-09-01',
        'no_kontrak_spk' => 'SPK/020', 'unit_id' => $this->kec->id,
        'created_by' => $this->admin->id, 'status' => 'submitted',
    ]);
    $theirs = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/021/IX/2025', 'tanggal_penerimaan' => '2025-09-01',
        'no_kontrak_spk' => 'SPK/021', 'unit_id' => $otherKec->id,
        'created_by' => $otherAdmin->id, 'status' => 'submitted',
    ]);

    $this->actingAs($this->admin)->get('/penerimaan-aset')
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($data) => collect($data)->pluck('id')->all() === [$mine->id])
        );

    $this->actingAs($this->kasubag)->get('/penerimaan-aset')
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === collect([$mine->id, $theirs->id])->sort()->values()->all())
        );
});

it('shows the approve/reject actions only to the eligible current-step approver', function () {
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/030/IX/2025', 'tanggal_penerimaan' => '2025-09-01',
        'no_kontrak_spk' => 'SPK/030', 'unit_id' => $this->kec->id,
        'created_by' => $this->admin->id, 'status' => 'submitted',
    ]);
    $ba->items()->create([
        'nama_aset' => 'Printer', 'category_id' => $this->category->id,
        'jumlah_unit' => 1, 'nilai_per_unit' => 2000000, 'kondisi_awal' => 'baik',
    ]);
    app(ApprovalWorkflowService::class)->submit($ba, 'penerimaan_aset', $this->admin);

    $this->actingAs($this->kasubag)->get("/penerimaan-aset/{$ba->id}")
        ->assertInertia(fn (Assert $page) => $page->where('can.act', true));

    $camat = userWithRole('camat', $this->kec);
    $this->actingAs($camat)->get("/penerimaan-aset/{$ba->id}")
        ->assertInertia(fn (Assert $page) => $page->where('can.act', false));
});

it('passes existingAssetNames grouped by category to create and edit views', function () {
    Asset::factory()->create([
        'category_id' => $this->category->id,
        'nama_aset' => 'Lap Top',
    ]);

    $this->actingAs($this->admin)
        ->get(route('penerimaan-aset.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Penerimaan/Create')
            ->where('existingAssetNames', fn ($names) => in_array('Lap Top', $names[$this->category->id] ?? []))
        );
});

test('user dengan izin penerimaan.create dapat melihat draft penerimaan di unitnya', function () {
    $unit = makeKecamatan('Kecamatan Custom');
    $role = Role::create(['name' => 'staf_pengadaan', 'guard_name' => 'web']);
    $role->givePermissionTo(['penerimaan.view', 'penerimaan.create']);

    $user = userWithRole('staf_pengadaan', $unit);

    BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/TEST/DRAFT/01',
        'tanggal_penerimaan' => '2026-10-06',
        'sumber_perolehan' => 'APBD',
        'no_kontrak_spk' => 'SPK/TEST/01',
        'unit_id' => $unit->id,
        'created_by' => $user->id,
        'status' => BeritaAcaraStatus::Draft,
    ]);

    $response = $this->actingAs($user)->get(route('penerimaan-aset.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
});

it('lets super-admin and all-scope users without a unit create, edit, and delete penerimaan by choosing a unit', function () {
    $superAdmin = userWithRole('super-admin');

    $this->actingAs($superAdmin)
        ->get(route('penerimaan-aset.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Penerimaan/Create')
            ->where('defaultUnitId', null)
            ->has('units', 1)
        );

    $payload = [
        'no_berita_acara' => 'BA/SA/001',
        'tanggal_penerimaan' => '2026-10-12',
        'no_kontrak_spk' => 'SPK/SA/001',
        'status' => 'draft',
        'items' => [[
            'nama_aset' => 'Scanner',
            'category_id' => $this->category->id,
            'jumlah_unit' => 1,
            'nilai_perolehan' => 1500000,
            'nilai_per_unit' => 1500000,
            'kondisi_awal' => 'baik',
        ]],
    ];

    // Without unit_id, a unitless user gets a clear validation error.
    $this->actingAs($superAdmin)
        ->from(route('penerimaan-aset.create'))
        ->post(route('penerimaan-aset.store'), $payload)
        ->assertSessionHasErrors('unit_id');

    // With unit_id, super-admin can save draft, view it, see it in index, edit it, and delete it.
    $this->actingAs($superAdmin)
        ->post(route('penerimaan-aset.store'), $payload + ['unit_id' => $this->kec->id])
        ->assertRedirect();

    $draft = BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/SA/001')->firstOrFail();
    expect($draft->unit_id)->toBe($this->kec->id)
        ->and($draft->created_by)->toBe($superAdmin->id);

    $this->actingAs($superAdmin)->get(route('penerimaan-aset.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', true)
            ->where('items.data', fn ($data) => collect($data)->pluck('id')->contains($draft->id))
        );

    $this->actingAs($superAdmin)->get(route('penerimaan-aset.show', $draft))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.edit', true)->where('can.delete', true));

    $this->actingAs($superAdmin)->get(route('penerimaan-aset.edit', $draft))->assertOk();
    $this->actingAs($superAdmin)->delete(route('penerimaan-aset.destroy', $draft))->assertRedirect(route('penerimaan-aset.index'));
    expect(BeritaAcaraPenerimaan::whereKey($draft->id)->exists())->toBeFalse();
});

it('forbids unitless own-scope users from creating and rejects out-of-scope unit_id tampering', function () {
    $role = Role::create(['name' => 'operator_tanpa_unit', 'guard_name' => 'web', 'unit_scope' => 'own']);
    $role->givePermissionTo('penerimaan.create');
    $unitlessOwn = userWithRole('operator_tanpa_unit');

    $this->actingAs($unitlessOwn)->get(route('penerimaan-aset.create'))->assertForbidden();

    $otherUnit = makeKecamatan('Kecamatan Asing');
    $this->actingAs($this->admin)
        ->from(route('penerimaan-aset.create'))
        ->post(route('penerimaan-aset.store'), [
            'unit_id' => $otherUnit->id,
            'no_berita_acara' => 'BA/TAMPER/001',
            'tanggal_penerimaan' => '2026-10-12',
            'no_kontrak_spk' => 'SPK/T/001',
            'status' => 'draft',
            'items' => [[
                'nama_aset' => 'Meja',
                'category_id' => $this->category->id,
                'jumlah_unit' => 1,
                'nilai_per_unit' => 500000,
                'kondisi_awal' => 'baik',
            ]],
        ])
        ->assertSessionHasErrors('unit_id');
});

it('aligns granular draft visibility across index and show for create, update, and delete permissions', function () {
    $createOnlyRole = Role::create(['name' => 'ba_create_only', 'guard_name' => 'web', 'unit_scope' => 'own']);
    $createOnlyRole->givePermissionTo(['penerimaan.view', 'penerimaan.create']);
    $creator = userWithRole('ba_create_only', $this->kec);

    $deleteOnlyRole = Role::create(['name' => 'ba_delete_only', 'guard_name' => 'web', 'unit_scope' => 'own']);
    $deleteOnlyRole->givePermissionTo(['penerimaan.view', 'penerimaan.delete']);
    $deleter = userWithRole('ba_delete_only', $this->kec);

    $this->actingAs($creator)->post(route('penerimaan-aset.store'), [
        'no_berita_acara' => 'BA/GRAN/001',
        'tanggal_penerimaan' => '2026-10-12',
        'no_kontrak_spk' => 'SPK/G/001',
        'status' => 'draft',
        'items' => [[
            'nama_aset' => 'Kursi',
            'category_id' => $this->category->id,
            'jumlah_unit' => 1,
            'nilai_per_unit' => 300000,
            'kondisi_awal' => 'baik',
        ]],
    ])->assertRedirect();

    $draft = BeritaAcaraPenerimaan::where('no_berita_acara', 'BA/GRAN/001')->firstOrFail();

    // Creator without penerimaan.update can view the draft they just created, but cannot edit or delete it.
    $this->actingAs($creator)->get(route('penerimaan-aset.show', $draft))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.edit', false)->where('can.delete', false));

    // Peer with penerimaan.view + penerimaan.delete (no create/update) sees the draft in index and can open show to delete it.
    $this->actingAs($deleter)->get(route('penerimaan-aset.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('items.data', fn ($d) => collect($d)->pluck('id')->contains($draft->id)));

    $this->actingAs($deleter)->get(route('penerimaan-aset.show', $draft))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.edit', false)->where('can.delete', true));
});

it('forbids viewing a submitted penerimaan detail when penerimaan.view is revoked', function () {
    $ba = BeritaAcaraPenerimaan::create([
        'no_berita_acara' => 'BA/REV/001',
        'tanggal_penerimaan' => '2026-10-12',
        'no_kontrak_spk' => 'SPK/REV/001',
        'unit_id' => $this->kec->id,
        'created_by' => $this->admin->id,
        'status' => BeritaAcaraStatus::Submitted,
    ]);

    $noViewRole = Role::create(['name' => 'tanpa_view_ba', 'guard_name' => 'web', 'unit_scope' => 'own']);
    $noViewRole->givePermissionTo('dashboard.view');
    $user = userWithRole('tanpa_view_ba', $this->kec);

    $this->actingAs($user)->get(route('penerimaan-aset.show', $ba))->assertForbidden();
});
