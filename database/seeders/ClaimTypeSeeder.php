<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Organization\ProvisionBranchDefaultsAction;
use App\Models\Branch;
use Illuminate\Database\Seeder;

class ClaimTypeSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(ProvisionBranchDefaultsAction::class);
        $branches = Branch::query()->where('is_active', true)->get();

        foreach ($branches as $branch) {
            $provisioner->provisionClaimDefaults($branch);
        }
    }
}
