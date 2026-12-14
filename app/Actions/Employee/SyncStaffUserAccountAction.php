<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SyncStaffUserAccountAction
{
    /**
     * @param  array{
     *   mode: string,
     *   existing_user_id?: int|string|null,
     *   name?: string|null,
     *   email?: string|null,
     *   password?: string|null,
     *   role_name?: string|null,
     *   is_active?: bool
     * }  $data
     */
    public function execute(Employment $employment, array $data, User $actor): User
    {
        $branch = $employment->branch;
        if (! $branch instanceof Branch) {
            throw new LogicException(__('hrppn.errors.branch_not_found'));
        }

        $roleName = $this->sanitizeRoleName(
            requestedRole: is_string($data['role_name'] ?? null) ? $data['role_name'] : SystemRole::Staff->value,
            branch: $branch,
            actor: $actor,
        );
        $isActive = (bool) ($data['is_active'] ?? true);

        return DB::transaction(function () use ($employment, $branch, $data, $roleName, $isActive): User {
            $employee = $employment->employee;
            $mode = $data['mode'];

            if ($mode === 'link') {
                $existingId = (int) ($data['existing_user_id'] ?? 0);
                /** @var User $user */
                $user = User::query()->findOrFail($existingId);

                Employee::query()
                    ->where('user_id', $user->getKey())
                    ->whereKeyNot($employee->getKey())
                    ->update(['user_id' => null]);

                $user->forceFill(['is_active' => $isActive])->save();
            } else {
                $user = $employee->user;
                $payload = [
                    'name' => trim((string) ($data['name'] ?? $employee->full_name)),
                    'email' => mb_strtolower(trim((string) ($data['email'] ?? ''))),
                    'locale' => $user instanceof User ? $user->locale : 'ms',
                    'is_active' => $isActive,
                ];

                if (filled($data['password'] ?? null)) {
                    $payload['password'] = Hash::make((string) $data['password']);
                }

                if ($user instanceof User) {
                    $user->update($payload);
                } else {
                    $payload['email_verified_at'] = now();
                    /** @var User $user */
                    $user = User::query()->create($payload);
                }
            }

            $hasDefaultBranch = $user->branches()->wherePivot('is_default', true)->exists();
            $user->branches()->syncWithoutDetaching([
                $branch->getKey() => ['is_default' => ! $hasDefaultBranch],
            ]);

            app(PermissionRegistrar::class)->setPermissionsTeamId($branch->getKey());
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
                'branch_id' => $branch->getKey(),
            ]);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->syncRoles([$roleName]);

            if ($employee->user_id !== $user->getKey()) {
                $employee->update(['user_id' => $user->getKey()]);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $user;
        });
    }

    public function unlink(Employment $employment): void
    {
        $employment->employee->update(['user_id' => null]);
    }

    /**
     * @return array<string, string>
     */
    public static function allowedRoleOptions(Branch $branch, ?User $actor): array
    {
        $options = SystemRole::options();

        if ($actor === null || ! $actor->isSuperAdmin()) {
            unset($options[SystemRole::SuperAdmin->value]);

            if ($branch->type === BranchType::PPN) {
                unset($options[SystemRole::BranchAdmin->value]);
            } else {
                unset($options[SystemRole::HrPpn->value]);
            }
        }

        return $options;
    }

    private function sanitizeRoleName(string $requestedRole, Branch $branch, User $actor): string
    {
        $allowed = self::allowedRoleOptions($branch, $actor);

        if (array_key_exists($requestedRole, $allowed)) {
            return $requestedRole;
        }

        return SystemRole::Staff->value;
    }
}
