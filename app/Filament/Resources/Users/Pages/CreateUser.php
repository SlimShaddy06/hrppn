<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Enums\SystemRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Branch;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $selectedRole = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->selectedRole = isset($data['role_name']) && is_string($data['role_name'])
            ? $data['role_name']
            : null;
        unset($data['role_name']);

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $record */
        $record = $this->record;
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Branch) {
            return;
        }

        /** @var User|null $actor */
        $actor = Auth::user();
        if ($actor !== null && ! $actor->isStateWideUser()) {
            $record->branches()->sync([$tenant->getKey()]);
        } else {
            $record->branches()->syncWithoutDetaching([$tenant->getKey()]);
        }

        $roleName = $this->selectedRole ?? SystemRole::Staff->value;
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
