<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\User;
use App\Support\BranchContext;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class SetBranchContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        $context = app(BranchContext::class);

        if ($tenant instanceof Branch) {
            $context->setBranch($tenant);

            $teamId = $tenant->getKey();
            $user = Auth::user();

            if ($user instanceof User) {
                $teamId = $this->resolveEffectiveTeamId($user, $tenant);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }

            app(PermissionRegistrar::class)->setPermissionsTeamId($teamId);
        } else {
            $context->clear();
        }

        return $next($request);
    }

    protected function resolveEffectiveTeamId(User $user, Branch $tenant): int
    {
        $tableNames = config('permission.table_names');
        $hasDirectRoleInTenant = DB::table($tableNames['model_has_roles'])
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->getKey())
            ->where('branch_id', $tenant->getKey())
            ->exists();

        if ($hasDirectRoleInTenant) {
            return $tenant->getKey();
        }

        // State-wide HR PPN users keep their PPNT permissions when inspecting other branches.
        if ($user->hasAnyBranchRole([SystemRole::HrPpn->value])) {
            $ppnBranchId = Branch::query()
                ->where('type', BranchType::PPN)
                ->value('id');

            if ($ppnBranchId !== null) {
                return (int) $ppnBranchId;
            }
        }

        return $tenant->getKey();
    }
}
