<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Grade;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GradePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Grade');
    }

    public function view(User $user, Grade $grade): bool
    {
        return $user->can('View:Grade');
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Grade') && $user->isStateWideUser();
    }

    public function update(User $user, Grade $grade): bool
    {
        return $user->can('Update:Grade') && $user->isStateWideUser();
    }

    public function delete(User $user, Grade $grade): bool
    {
        return $user->can('Delete:Grade') && $user->isStateWideUser();
    }
}
