<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\BranchType;
use App\Models\Branch;
use App\Models\User;
use App\Support\BranchContext;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
                $registrar = app(PermissionRegistrar::class);
                $previousTeamId = $registrar->getPermissionsTeamId();
                $teamId = $this->resolveEffectiveTeamId($user, $tenant);

                if ($previousTeamId !== $teamId) {
                    if ($user->relationLoaded('roles')) {
                        $user->unsetRelation('roles');
                    }
                    if ($user->relationLoaded('permissions')) {
                        $user->unsetRelation('permissions');
                    }
                }
            }

            app(PermissionRegistrar::class)->setPermissionsTeamId($teamId);
        } else {
            $context->clear();
        }

        return $next($request);
    }

    protected function resolveEffectiveTeamId(User $user, Branch $tenant): int
    {
        if ($user->hasDirectRoleInBranch((int) $tenant->getKey())) {
            return $tenant->getKey();
        }

        // System Admin retains root PPN team permissions when inspecting any branch.
        if ($user->isSuperAdmin()) {
            $ppnBranchId = Cache::remember('hrppn:ppn_branch_id', 300, static function (): ?int {
                $id = Branch::query()
                    ->where('type', BranchType::PPN)
                    ->value('id');

                return $id !== null ? (int) $id : null;
            });

            if ($ppnBranchId !== null) {
                return $ppnBranchId;
            }
        }

        return $tenant->getKey();
    }
}
