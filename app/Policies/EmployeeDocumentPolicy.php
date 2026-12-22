<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\PermissionRegistrar;

class EmployeeDocumentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeDocument');
    }

    public function view(User $user, EmployeeDocument $document): bool
    {
        if ($document->employee?->user_id === $user->getKey()) {
            return true;
        }

        $activeBranchId = app(BranchContext::class)->id();

        if ($activeBranchId !== null) {
            return $document->branch_id === $activeBranchId && $user->can('View:EmployeeDocument');
        }

        // Signed download routes operate outside Filament tenant URLs: verify branch membership + permission.
        if ($user->isStateWideUser()) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            $ppnId = Branch::query()->where('type', BranchType::PPN)->value('id');
            if ($ppnId !== null) {
                app(PermissionRegistrar::class)->setPermissionsTeamId((int) $ppnId);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }

            return $user->can('View:EmployeeDocument');
        }

        if (! $user->branches()->whereKey($document->branch_id)->exists()) {
            return false;
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($document->branch_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user->can('View:EmployeeDocument')
            || $user->hasRole(SystemRole::BranchAdmin->value);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeDocument');
    }

    public function delete(User $user, EmployeeDocument $document): bool
    {
        $activeBranchId = app(BranchContext::class)->id();

        return $user->can('Delete:EmployeeDocument')
            && ($activeBranchId === null ? $user->isStateWideUser() : $document->branch_id === $activeBranchId);
    }
}
