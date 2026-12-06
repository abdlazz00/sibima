<?php

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->kec = makeKecamatan();
    $this->sub = AssetCategory::factory()->subcategory()->create(['code' => '1.3.2.05.01']);
    $this->asset = Asset::factory()->create(['unit_id' => $this->kec->id, 'category_id' => $this->sub->id]);
});

it('renders csrf-token meta tag in root layout so PrintLabelModal POST requests succeed', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('<meta name="csrf-token" content="', false);
});

it('forbids printing a prepared label ticket if aset.print-label permission is revoked afterwards', function () {
    $role = Role::create(['name' => 'pencetak_sementara', 'display_name' => 'Pencetak', 'unit_scope' => 'own', 'is_system' => false]);
    $role->givePermissionTo(['aset.view', 'aset.print-label']);
    $user = userWithRole('pencetak_sementara', $this->kec);

    $prepare = $this->actingAs($user)
        ->postJson(route('assets.labels.prepare'), ['ids' => [$this->asset->id], 'size' => 'kecil'])
        ->assertOk();

    $ticketUrl = $prepare->json('url');

    $role->revokePermissionTo('aset.print-label');

    $this->actingAs($user->fresh())
        ->get($ticketUrl)
        ->assertForbidden();
});

it('returns 404 when all assets in a prepared print ticket have been deleted', function () {
    $admin = userWithRole('admin_kecamatan', $this->kec);

    $prepare = $this->actingAs($admin)
        ->postJson(route('assets.labels.prepare'), ['ids' => [$this->asset->id], 'size' => 'kecil'])
        ->assertOk();

    $ticketUrl = $prepare->json('url');
    $this->asset->delete();

    $this->actingAs($admin)
        ->get($ticketUrl)
        ->assertNotFound();
});

it('exposes can.printLabel accurately on AssetController::show based on aset.print-label permission', function () {
    $role = Role::create(['name' => 'penonton_aset', 'display_name' => 'Penonton', 'unit_scope' => 'own', 'is_system' => false]);
    $role->givePermissionTo('aset.view');
    $viewer = userWithRole('penonton_aset', $this->kec);
    $admin = userWithRole('admin_kecamatan', $this->kec);

    $this->actingAs($viewer)
        ->get(route('assets.show', $this->asset))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.printLabel', false));

    $this->actingAs($admin)
        ->get(route('assets.show', $this->asset))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.printLabel', true));
});
