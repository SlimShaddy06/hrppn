<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name_ms
 * @property string $name_en
 * @property bool $is_paid
 * @property bool $requires_document
 * @property bool $allow_half_day
 * @property bool $allow_carry_forward
 * @property float $max_carry_forward_days
 * @property string|null $gender_restriction
 * @property float $default_days
 * @property bool $is_active
 * @property-read string $localized_name
 */
class LeaveType extends Model
{
    use BelongsToBranch, HasAuditColumns, HasLocalizedName, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'code',
        'name_ms',
        'name_en',
        'is_paid',
        'requires_document',
        'allow_half_day',
        'allow_carry_forward',
        'max_carry_forward_days',
        'gender_restriction',
        'default_days',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'requires_document' => 'boolean',
            'allow_half_day' => 'boolean',
            'allow_carry_forward' => 'boolean',
            'max_carry_forward_days' => 'float',
            'default_days' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['code', 'name_ms', 'name_en', 'is_paid', 'requires_document', 'default_days', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<LeavePolicy, $this>
     */
    public function policies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class);
    }
}
