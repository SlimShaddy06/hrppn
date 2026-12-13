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
                'name' => 'Super Admin HRPPN',
                'email' => 'superadmin@ppnt.test',
                'branch_code' => 'PPNT',
                'role' => SystemRole::SuperAdmin,
            ],
            [
                'name' => 'HR Negeri PPNT',
                'email' => 'hrppn@ppnt.test',
                'branch_code' => 'PPNT',
                'role' => SystemRole::HrPpn,
            ],
            [
                'name' => 'Pentadbir PPK Besut',
                'email' => 'admin.bst@ppnt.test',
                'branch_code' => 'PPK-BST',
                'role' => SystemRole::BranchAdmin,
            ],
            [
                'name' => 'Pentadbir PPK Kemaman',
                'email' => 'admin.kmn@ppnt.test',
                'branch_code' => 'PPK-KMN',
                'role' => SystemRole::BranchAdmin,
            ],
            [
                'name' => 'Pegawai Payroll Besut',
                'email' => 'payroll.bst@ppnt.test',
                'branch_code' => 'PPK-BST',
                'role' => SystemRole::PayrollOfficer,
            ],
            [
                'name' => 'Pengurus Pelulus Besut',
                'email' => 'pelulus.bst@ppnt.test',
                'branch_code' => 'PPK-BST',
                'role' => SystemRole::BranchApprover,
            ],
            [
                'name' => 'Penyelia Unit Besut',
                'email' => 'penyelia.bst@ppnt.test',
                'branch_code' => 'PPK-BST',
                'role' => SystemRole::Supervisor,
            ],
            [
                'name' => 'Staf PPK Besut',
                'email' => 'staf.bst@ppnt.test',
                'branch_code' => 'PPK-BST',
                'role' => SystemRole::Staff,
            ],
            [
                'name' => 'Auditor Dalaman PPNT',
                'email' => 'auditor@ppnt.test',
                'branch_code' => 'PPNT',
                'role' => SystemRole::Auditor,
            ],
        ];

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
