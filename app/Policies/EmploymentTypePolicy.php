<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmploymentType;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmploymentTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmploymentType');
    }

    public function view(User $user, EmploymentType $employmentType): bool
    {
        return $user->can('View:EmploymentType');
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmploymentType') && $user->isStateWideUser();
    }

    public function update(User $user, EmploymentType $employmentType): bool
    {
        return $user->can('Update:EmploymentType') && $user->isStateWideUser();
    }

    public function delete(User $user, EmploymentType $employmentType): bool
    {
        return $user->can('Delete:EmploymentType') && $user->isStateWideUser();
    }
}
