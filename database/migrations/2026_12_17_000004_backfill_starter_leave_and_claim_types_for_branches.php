<?php

declare(strict_types=1);

use App\Actions\Organization\ProvisionBranchDefaultsAction;
use App\Models\Branch;
use App\Models\ClaimType;
use App\Models\LeaveType;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $provisioner = app(ProvisionBranchDefaultsAction::class);

        foreach (Branch::query()->get() as $branch) {
            $hasLeaveTypes = LeaveType::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->exists();

            if (! $hasLeaveTypes) {
                $provisioner->provisionLeaveDefaults($branch);
            }

            $hasClaimTypes = ClaimType::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->exists();

            if (! $hasClaimTypes) {
                $provisioner->provisionClaimDefaults($branch);
            }
        }
    }

    public function down(): void
    {
        // Backfill data migration intentionally does not remove branch leave/claim types.
    }
};
