<?php

namespace App\Support;

/**
 * Single source of truth for permission names used by seeders, the permission
 * matrix UI and every gate check across the application.
 */
class PermissionRegistry
{
    /** Permission groups: group key => [label, [ability => label]] */
    public const GROUPS = [
        'dashboard' => [
            'label' => 'Dashboard',
            'permissions' => [
                'dashboard.view' => 'Melihat dashboard',
            ],
        ],
        'peminjaman' => [
            'label' => 'Peminjaman',
            'permissions' => [
                'peminjaman.view' => 'Melihat peminjaman',
                'peminjaman.create' => 'Menambah peminjaman',
                'peminjaman.update' => 'Mengubah peminjaman',
                'peminjaman.delete' => 'Menghapus peminjaman',
                'peminjaman.approve' => 'Menyetujui / menolak peminjaman',
                'peminjaman.export' => 'Mengunduh laporan peminjaman',
            ],
        ],
        'ruangan' => [
            'label' => 'Ruangan',
            'permissions' => [
                'ruangan.view' => 'Melihat ruangan',
                'ruangan.create' => 'Menambah ruangan',
                'ruangan.update' => 'Mengubah ruangan',
                'ruangan.delete' => 'Menghapus ruangan',
                'ruangan.export' => 'Mengunduh laporan ruangan',
            ],
        ],
        'keluhan' => [
            'label' => 'Keluhan',
            'permissions' => [
                'keluhan.view' => 'Melihat keluhan',
                'keluhan.create' => 'Menambah keluhan',
                'keluhan.update' => 'Mengubah keluhan',
                'keluhan.delete' => 'Menghapus keluhan',
                'keluhan.resolve' => 'Menanggapi keluhan',
                'keluhan.export' => 'Mengunduh laporan keluhan',
            ],
        ],
        'pengguna' => [
            'label' => 'Pengguna',
            'permissions' => [
                'pengguna.view' => 'Melihat pengguna',
                'pengguna.create' => 'Menambah pengguna',
                'pengguna.update' => 'Mengubah pengguna',
                'pengguna.delete' => 'Menghapus pengguna',
                'pengguna.export' => 'Mengunduh data pengguna',
                'pengguna.reset-cooldown' => 'Mereset cooldown login pengguna',
                'pengguna.toggle-admin' => 'Mengubah status admin pengguna',
            ],
        ],
        'monitor' => [
            'label' => 'Monitor Ruangan',
            'permissions' => [
                'monitor.view' => 'Melihat monitor ruangan',
            ],
        ],
        'login-log' => [
            'label' => 'Log Sistem',
            'permissions' => [
                'login-log.view' => 'Melihat log login',
                'login-log.delete' => 'Menghapus log login',
            ],
        ],
        'role' => [
            'label' => 'Role & Permission',
            'permissions' => [
                'role.view' => 'Melihat role',
                'role.create' => 'Menambah role',
                'role.update' => 'Mengubah role',
                'role.delete' => 'Menghapus role',
                'permission.manage' => 'Mengatur permission role',
            ],
        ],
    ];

    /** @return array<int, string> */
    public static function all(): array
    {
        $names = [];

        foreach (self::GROUPS as $group) {
            $names = array_merge($names, array_keys($group['permissions']));
        }

        return $names;
    }

    /** @return array<string, string> */
    public static function optionsForGroup(string $group): array
    {
        return self::GROUPS[$group]['permissions'] ?? [];
    }

    public static function labelForGroup(string $group): string
    {
        return self::GROUPS[$group]['label'] ?? $group;
    }

    /**
     * Buat baris permission yang belum ada di database.
     * Mencegah `PermissionDoesNotExist` saat role disimpan sebelum seeder jalan.
     */
    public static function ensurePermissionsExist(?string $guard = null): void
    {
        $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (self::all() as $name) {
            \Spatie\Permission\Models\Permission::findOrCreate($name, $guard);
        }

        $registrar->forgetCachedPermissions();
    }

    /** Roles that must never be deleted, renamed, or stripped of permissions. */
    public const PROTECTED_ROLES = ['Admin', 'User'];
}
