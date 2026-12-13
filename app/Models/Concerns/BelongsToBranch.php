<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $branchId = app(BranchContext::class)->id();

            if ($branchId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('branch_id'), $branchId);
            }
        });

        static::creating(function (Model $model): void {
            $context = app(BranchContext::class);

            if ($context->isBypassed()) {
                return;
            }

            $branchId = $context->id();

            if ($branchId !== null) {
                // Always enforce the active tenant branch_id when inside a tenant context
                // to prevent form/request payload tampering.
                $model->setAttribute('branch_id', $branchId);
            }
        });
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
