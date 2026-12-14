<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CalculationType;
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
 * @property CalculationType $calculation_type
 * @property int $default_amount_sen
 * @property int $default_percent_bps
 * @property bool $is_recurring
 * @property bool $is_epf_applicable
 * @property bool $is_socso_applicable
 * @property bool $is_eis_applicable
 * @property bool $is_pcb_applicable
 * @property bool $is_active
 * @property-read string $localized_name
 */
class AllowanceType extends Model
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
        'calculation_type',
        'default_amount_sen',
        'default_percent_bps',
        'is_recurring',
        'is_epf_applicable',
        'is_socso_applicable',
        'is_eis_applicable',
        'is_pcb_applicable',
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
            'calculation_type' => CalculationType::class,
            'default_amount_sen' => 'integer',
            'default_percent_bps' => 'integer',
            'is_recurring' => 'boolean',
            'is_epf_applicable' => 'boolean',
            'is_socso_applicable' => 'boolean',
            'is_eis_applicable' => 'boolean',
            'is_pcb_applicable' => 'boolean',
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
