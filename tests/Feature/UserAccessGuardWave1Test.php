<?php

use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->kec = makeKecamatan();
    $this->superAdmin = userWithRole('super-admin');
});

it('prevents sole global admin from narrowing their own role unit_scope to own', function () {
    $role = Role::findByName('super-admin');

    $this->actingAs($this->superAdmin)
        ->put(route('roles.update', $role), [
            'display_name' => 'Super Admin',
            'unit_scope' => 'own',
        ])
        ->assertSessionHasErrors('unit_scope');

    expect($role->fresh()->unit_scope)->toBe('all');
});

it('prevents sole global admin from setting unit_scope_override to own on self', function () {
    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $this->superAdmin), [
            'email' => $this->superAdmin->email,
            'is_active' => true,
            'role' => 'super-admin',
            'unit_scope_override' => 'own',
        ])
        ->assertSessionHas('error');

    expect($this->superAdmin->fresh()->unit_scope_override)->toBeNull();
});

it('does not count a unit-scoped user with direct access permissions as a global AccessGuard holder', function () {
    $localAdmin = userWithRole('admin_kecamatan', $this->kec);
    $localAdmin->givePermissionTo(['pengaturan.role', 'user.manage-access']);

    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $this->superAdmin), [
            'email' => $this->superAdmin->email,
            'is_active' => true,
            'role' => 'admin_kecamatan',
        ])
        ->assertSessionHas('error');

    expect($this->superAdmin->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('blocks changing is_active via users.update without user.toggle-status permission', function () {
    $managerRole = Role::create(['name' => 'user_mgr', 'display_name' => 'User Mgr', 'unit_scope' => 'own', 'is_system' => false]);
    $managerRole->givePermissionTo(['user.view', 'user.manage-access', 'aset.view']);
    $manager = User::factory()->create(['unit_id' => $this->kec->id])->assignRole($managerRole);

    $targetRole = Role::create(['name' => 'viewer_unit', 'display_name' => 'Viewer', 'unit_scope' => 'own', 'is_system' => false]);
    $targetRole->givePermissionTo(['aset.view']);
    $target = User::factory()->create(['unit_id' => $this->kec->id, 'is_active' => true])->assignRole($targetRole);

    $this->actingAs($manager)
        ->put(route('users.update', $target), [
            'email' => $target->email,
            'is_active' => false,
            'role' => 'viewer_unit',
        ])
        ->assertSessionHasErrors('is_active');

    expect($target->fresh()->is_active)->toBeTrue();
});

it('handles explicit null permissions and direct_permissions without TypeError', function () {
    $this->actingAs($this->superAdmin)
        ->post(route('roles.store'), [
            'name' => 'role_kosong',
            'display_name' => 'Role Kosong',
            'unit_scope' => 'own',
            'permissions' => null,
        ])
        ->assertRedirect(route('roles.index'));

    $role = Role::where('name', 'role_kosong')->firstOrFail();

    $this->actingAs($this->superAdmin)
        ->put(route('roles.update', $role), [
            'name' => 'role_kosong',
            'display_name' => 'Role Kosong 2',
            'unit_scope' => 'own',
            'permissions' => null,
        ])
        ->assertRedirect(route('roles.index'));

    $target = userWithRole('admin_kecamatan', $this->kec);

    $this->actingAs($this->superAdmin)
        ->put(route('users.update', $target), [
            'email' => $target->email,
            'is_active' => true,
            'role' => 'admin_kecamatan',
            'direct_permissions' => null,
        ])
        ->assertRedirect(route('users.show', $target));
});
