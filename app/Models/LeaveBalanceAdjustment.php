<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $leave_entitlement_id
 * @property float $adjusted_days
 * @property string $reason
 * @property int $adjusted_by
 * @property-read LeaveEntitlement $entitlement
 * @property-read User $adjuster
 */
class LeaveBalanceAdjustment extends Model
{
    use BelongsToBranch;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'leave_entitlement_id',
        'adjusted_days',
        'reason',
        'adjusted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adjusted_days' => 'float',
        ];
    }

    /**
     * @return BelongsTo<LeaveEntitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(LeaveEntitlement::class, 'leave_entitlement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
