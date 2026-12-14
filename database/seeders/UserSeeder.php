<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Hrppn@2026!');

        $demoAccounts = [
            [
                'name' => 'Admin Sistem HRPPN',
                'email' => 'superadmin@ppn.test',
                'branch_code' => 'PPN',
                'role' => SystemRole::SuperAdmin,
            ],
            [
                'name' => 'HR PPN',
                'email' => 'hrppn@ppn.test',
                'branch_code' => 'PPN',
                'role' => SystemRole::HrPpn,
            ],
            [
                'name' => 'HR PPK Besut',
                'email' => 'admin.bst@ppn.test',
                'branch_code' => 'PPKBESUT',
                'role' => SystemRole::BranchAdmin,
            ],
            [
                'name' => 'HR PPK Kuala Terengganu',
                'email' => 'admin.ktg@ppn.test',
                'branch_code' => 'PPKKTERENGGANU',
                'role' => SystemRole::BranchAdmin,
            ],
            [
                'name' => 'HR PPK Kemaman',
                'email' => 'admin.kmn@ppn.test',
                'branch_code' => 'PPKKEMAMAN',
                'role' => SystemRole::BranchAdmin,
            ],
            [
                'name' => 'Staf PPK Besut',
                'email' => 'staf.bst@ppn.test',
                'branch_code' => 'PPKBESUT',
                'role' => SystemRole::Staff,
            ],
        ];

        User::query()
            ->whereIn('email', [
                'payroll.bst@ppn.test',
                'pelulus.bst@ppn.test',
                'penyelia.bst@ppn.test',
                'auditor@ppn.test',
            ])
            ->forceDelete();

        foreach ($demoAccounts as $account) {
            /** @var Branch|null $branch */
            $branch = Branch::query()->where('code', $account['branch_code'])->first();
            if ($branch === null) {
                continue;
            }

            /** @var User $user */
            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => $password,
                    'email_verified_at' => now(),
                    'locale' => 'ms',
                    'is_active' => true,
                ],
            );

            $user->branches()->syncWithoutDetaching([
                $branch->getKey() => ['is_default' => true],
            ]);

            app(PermissionRegistrar::class)->setPermissionsTeamId($branch->getKey());
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->syncRoles([$account['role']->value]);
        }
    }
}
