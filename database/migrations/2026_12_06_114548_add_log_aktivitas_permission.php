<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menambahkan permission pengaturan.log-aktivitas dan memberikannya ke role super-admin yang sudah ada.
 * Aditif dan idempoten: aman dijalankan ulang tanpa menimpa pengaturan permission lainnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate('pengaturan.log-aktivitas', 'web');

        Role::where('name', 'super-admin')->first()?->givePermissionTo('pengaturan.log-aktivitas');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Data; tidak dikembalikan. */
    public function down(): void {}
};
