<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Pages;

use App\Actions\Organization\ProvisionBranchDefaultsAction;
use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Resources\Branches\BranchResource;
use App\Models\Branch;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;

    protected bool $shouldCreateBranchAdmin = false;

    protected ?string $adminName = null;

    protected ?string $adminIcNo = null;

    protected ?string $adminEmail = null;

    protected ?string $adminPassword = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->shouldCreateBranchAdmin = ! empty($data['create_branch_admin']);
        $this->adminName = isset($data['admin_name']) && is_string($data['admin_name'])
            ? trim($data['admin_name'])
            : null;
        $this->adminIcNo = isset($data['admin_ic_no']) && is_string($data['admin_ic_no'])
            ? trim($data['admin_ic_no'])
            : null;
        $this->adminEmail = isset($data['admin_email']) && is_string($data['admin_email'])
            ? mb_strtolower(trim($data['admin_email']))
            : null;
        $this->adminPassword = isset($data['admin_password']) && is_string($data['admin_password'])
            ? $data['admin_password']
            : null;

        unset(
            $data['create_branch_admin'],
            $data['admin_name'],
            $data['admin_ic_no'],
            $data['admin_email'],
            $data['admin_password'],
            $data['admin_password_confirmation'],
        );

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Branch $branch */
        $branch = $this->record;

        app(ProvisionBranchDefaultsAction::class)->execute($branch);

        if (! $this->shouldCreateBranchAdmin || blank($this->adminEmail) || blank($this->adminPassword)) {
            return;
        }

        $roleName = $branch->type === BranchType::PPN
            ? SystemRole::HrPpn->value
            : SystemRole::BranchAdmin->value;

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $previousTenant = Filament::getTenant();

        try {
            Filament::setTenant($branch, isQuiet: true);

            /** @var User $adminUser */
            $adminUser = User::query()->create([
                'name' => filled($this->adminName) ? $this->adminName : 'Admin '.$branch->name,
                'email' => $this->adminEmail,
                'ic_no' => filled($this->adminIcNo) ? $this->adminIcNo : null,
                'password' => Hash::make($this->adminPassword),
                'email_verified_at' => now(),
                'locale' => 'ms',
                'is_active' => true,
            ]);

            $adminUser->branches()->sync([
                $branch->getKey() => ['is_default' => true],
            ]);

            $registrar->setPermissionsTeamId($branch->getKey());
            $adminUser->unsetRelation('roles')->unsetRelation('permissions');
            $adminUser->syncRoles([$roleName]);
        } finally {
            Filament::setTenant($previousTenant, isQuiet: true);
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->forgetCachedPermissions();
        }
    }
}
