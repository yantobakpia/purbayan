<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Support\PermissionRegistry;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    /** @var array<int, string> */
    protected array $submittedPermissions = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $assigned = $this->getRecord()->permissions()->pluck('name')->all();

        foreach (PermissionRegistry::GROUPS as $group => $config) {
            $data[RoleResource::PERMISSION_FIELD_PREFIX . $group] = array_values(
                array_intersect($assigned, array_keys($config['permissions']))
            );
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->submittedPermissions = RoleResource::extractPermissions($data);

        return $data;
    }

    protected function afterSave(): void
    {
        $role = $this->getRecord();

        // Admin bawaan tidak boleh kehilangan hak akses.
        if ($role->name === 'Admin') {
            PermissionRegistry::ensurePermissionsExist();
            $role->syncPermissions(PermissionRegistry::all());

            return;
        }

        // Tanpa izin mengatur permission, matriks dikunci: jangan sentuh permission role.
        if (! auth()->user()?->can('permission.manage')) {
            return;
        }

        if ($this->submittedPermissions !== []) {
            PermissionRegistry::ensurePermissionsExist();
        }

        $role->syncPermissions($this->submittedPermissions);
    }

    protected function getRedirectUrl(): string
    {
        return RoleResource::getUrl('index');
    }
}
