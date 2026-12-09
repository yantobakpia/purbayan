<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Support\PermissionRegistry;
use Filament\Resources\Pages\CreateRecord;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /** @var array<int, string> */
    protected array $submittedPermissions = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->submittedPermissions = RoleResource::extractPermissions($data);

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->submittedPermissions !== []) {
            PermissionRegistry::ensurePermissionsExist();
        }

        $this->getRecord()->syncPermissions($this->submittedPermissions);
    }

    protected function getRedirectUrl(): string
    {
        return RoleResource::getUrl('index');
    }
}
