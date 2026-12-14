<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name_ms
 * @property string $name_en
 * @property bool $is_mileage
 * @property array<int, array{up_to_km: int|float|null, rate_sen: int}>|null $mileage_tiers
 * @property int $annual_limit_sen
 * @property bool $requires_receipt
 * @property bool $is_active
 * @property-read string $localized_name
 */
class ClaimType extends Model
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
        'is_mileage',
        'mileage_tiers',
        'annual_limit_sen',
        'requires_receipt',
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
            'is_mileage' => 'boolean',
            'mileage_tiers' => 'array',
            'annual_limit_sen' => 'integer',
            'requires_receipt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
