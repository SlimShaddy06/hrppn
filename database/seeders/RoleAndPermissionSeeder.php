<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Organization\ProvisionBranchDefaultsAction;
use App\Models\Branch;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $provisioner = app(ProvisionBranchDefaultsAction::class);
        $provisioner->ensurePermissionsAndBuildMap();

        $branches = Branch::query()->get();
        foreach ($branches as $branch) {
            $provisioner->provisionRolesForBranch($branch, pruneUnknownRoles: true);
        }
    }
}
