<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * @property int|null $branch_id
 * @property-read Branch|null $branch
 */
class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $branchId = app(BranchContext::class)->id();

            if ($branchId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('branch_id'), $branchId);
            }
        });

        static::creating(function (self $activity): void {
            if ($activity->branch_id !== null) {
                return;
            }

            $subject = $activity->subject;
            if ($subject instanceof Branch) {
                $activity->branch_id = $subject->getKey();

                return;
            }

            if ($subject instanceof Model && $subject->getAttribute('branch_id') !== null) {
                $activity->branch_id = (int) $subject->getAttribute('branch_id');

                return;
            }

            $activity->branch_id = app(BranchContext::class)->id();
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
