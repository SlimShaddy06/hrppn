<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Enums\SystemRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Branch;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $selectedRole = null;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->selectedRole = isset($data['role_name']) && is_string($data['role_name'])
            ? $data['role_name']
            : null;
        unset($data['role_name']);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $record */
        $record = $this->record;
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Branch || $this->selectedRole === null) {
            return;
        }

        /** @var User|null $actor */
        $actor = Auth::user();
        $roleName = $this->selectedRole;

        if ($actor !== null && ! $actor->isStateWideUser() && in_array($roleName, [SystemRole::SuperAdmin->value, SystemRole::HrPpn->value], true)) {
            $roleName = SystemRole::Staff->value;
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->getKey());
        Role::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'web',
            'branch_id' => $tenant->getKey(),
        ]);
        $record->syncRoles([$roleName]);
    }
}
