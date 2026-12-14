<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StatutoryRateTable;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class StatutoryRateTablePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('ViewAny:StatutoryRateTable');
    }

    public function view(User $user, StatutoryRateTable $table): bool
    {
        return $user->isSuperAdmin() && $user->can('View:StatutoryRateTable');
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('Create:StatutoryRateTable');
    }

    public function update(User $user, StatutoryRateTable $table): bool
    {
        return $user->isSuperAdmin() && $user->can('Update:StatutoryRateTable');
    }

    public function delete(User $user, StatutoryRateTable $table): bool
    {
        return $user->isSuperAdmin() && $user->can('Delete:StatutoryRateTable');
    }
}
