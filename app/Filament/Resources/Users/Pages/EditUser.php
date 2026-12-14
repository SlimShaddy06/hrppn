<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Branch;
use App\Models\Employee;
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

    protected ?int $selectedEmployeeId = null;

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
        $this->selectedEmployeeId = filled($data['employee_id'] ?? null)
            ? (int) $data['employee_id']
            : null;
        unset($data['role_name'], $data['employee_id']);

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

        if ($actor === null || ! $actor->isSuperAdmin()) {
            if ($roleName === SystemRole::SuperAdmin->value) {
                $roleName = SystemRole::Staff->value;
            } elseif ($tenant->type === BranchType::PPN && $roleName === SystemRole::BranchAdmin->value) {
                $roleName = SystemRole::Staff->value;
            } elseif ($tenant->type !== BranchType::PPN && $roleName === SystemRole::HrPpn->value) {
                $roleName = SystemRole::Staff->value;
            }
        }

        /** @var list<int> $branchIds */
        $branchIds = $record->branches()->pluck('branches.id')->map(fn ($id): int => (int) $id)->all();
        if ($branchIds === []) {
            $branchIds = [$tenant->getKey()];
        }

        foreach ($branchIds as $branchId) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($branchId);
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
                'branch_id' => $branchId,
            ]);
            $record->unsetRelation('roles')->unsetRelation('permissions');
            $record->syncRoles([$roleName]);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->getKey());

        Employee::query()
            ->where('user_id', $record->getKey())
            ->when($this->selectedEmployeeId !== null, fn ($q) => $q->whereKeyNot($this->selectedEmployeeId))
            ->update(['user_id' => null]);

        if ($this->selectedEmployeeId !== null) {
            Employee::query()
                ->whereKey($this->selectedEmployeeId)
                ->update(['user_id' => $record->getKey()]);
        }
    }
}
