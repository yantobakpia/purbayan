<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'web';

        foreach (PermissionRegistry::all() as $name) {
            Permission::findOrCreate($name, $guard);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::findOrCreate('Admin', $guard);
        $admin->update(['description' => 'Administrator dengan akses penuh ke seluruh fitur.']);
        $admin->syncPermissions(PermissionRegistry::all());

        $user = Role::findOrCreate('User', $guard);
        $user->update(['description' => 'Pengguna umum: mengajukan dan memantau peminjaman sendiri.']);
        $user->syncPermissions([]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Backfill: pengguna admin lama otomatis memegang role Admin.
        User::where('is_admin', true)
            ->orWhere('email', 'admin@ruangan.com')
            ->get()
            ->each(fn (User $user) => $user->syncRoles([$admin]));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
