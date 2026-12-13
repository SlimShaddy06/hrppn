<?php

declare(strict_types=1);

namespace App\Actions\Organization;

use App\Models\Branch;
use App\Models\Employment;

class GenerateStaffNumberAction
{
    public function execute(Branch $branch): string
    {
        $prefix = strtoupper($branch->code).'-';

        $latestStaffNo = Employment::query()
            ->withoutGlobalScope('branch')
            ->withTrashed()
            ->where('branch_id', $branch->getKey())
            ->where('staff_no', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('staff_no');

        $nextNumber = 1;
        if (is_string($latestStaffNo) && preg_match('/(\d+)$/', $latestStaffNo, $matches) === 1) {
            $nextNumber = ((int) $matches[1]) + 1;
        }

        do {
            $candidate = $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $exists = Employment::query()
                ->withoutGlobalScope('branch')
                ->withTrashed()
                ->where('branch_id', $branch->getKey())
                ->where('staff_no', $candidate)
                ->exists();
            $nextNumber++;
        } while ($exists);

        return $candidate;
    }
}
