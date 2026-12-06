<?php

use App\Models\Pegawai;
use App\Models\Unit;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin_kelurahan');
    $this->kel = makeKelurahan(makeKecamatan(), 'Kelurahan Tembesi');
    $this->pegawai = Pegawai::factory()->create(['unit_id' => $this->kel->id, 'nama' => 'Budi Santoso']);
});

it('lets kasubag create a login account for a pegawai', function () {
    $this->actingAs(userWithRole('kasubag'))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'budi@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin_kelurahan',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $user = User::where('email', 'budi@simaset.test')->firstOrFail();

    expect($user->hasRole('admin_kelurahan'))->toBeTrue()
        ->and($user->unit_id)->toBe($this->kel->id)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($this->pegawai->refresh()->user_id)->toBe($user->id);
});

it('rejects creating a second login for an already-linked pegawai', function () {
    $this->actingAs(userWithRole('kasubag'))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'budi@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin_kelurahan',
        ]);

    $this->actingAs(userWithRole('kasubag'))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'budi2@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'lurah',
        ])
        ->assertSessionHasErrors('email');

    expect(User::where('email', 'budi2@simaset.test')->exists())->toBeFalse();
});

it('forbids admin_kelurahan from creating a login account', function () {
    $this->actingAs(userWithRole('admin_kelurahan', $this->kel))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'budi@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin_kelurahan',
        ])
        ->assertForbidden();
});

it('lets user create a login account with a custom role if permitted', function () {
    $kasubag = userWithRole('kasubag');
    $roleCustom = Role::create(['name' => 'operator_bmd', 'guard_name' => 'web']);
    $roleCustom->givePermissionTo('aset.view');

    $this->actingAs($kasubag)
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'operator@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'operator_bmd',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $user = User::where('email', 'operator@simaset.test')->firstOrFail();
    expect($user->hasRole('operator_bmd'))->toBeTrue();
});

it('rejects mismatched password_confirmation when creating pegawai login', function () {
    $this->actingAs(userWithRole('kasubag'))
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'mismatch@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'different123',
            'role' => 'admin_kelurahan',
        ])
        ->assertSessionHasErrors('password');

    expect(User::where('email', 'mismatch@simaset.test')->exists())->toBeFalse();
});

it('lets a unit-scoped user with pegawai.create-user assign a covered role even when held in another unit', function () {
    $kec = Unit::findOrFail($this->kel->parent_id);
    $kelB = makeKelurahan($kec, 'Kelurahan Lain');
    userWithRole('admin_kelurahan', $kelB);

    $kelAdmin = userWithRole('admin_kelurahan', $this->kel);
    $kelAdmin->givePermissionTo('pegawai.create-user');

    $this->actingAs($kelAdmin)
        ->post("/pegawais/{$this->pegawai->id}/user", [
            'email' => 'unitscoped@simaset.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin_kelurahan',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $created = User::where('email', 'unitscoped@simaset.test')->firstOrFail();
    expect($created->email_verified_at)->not->toBeNull();
});
