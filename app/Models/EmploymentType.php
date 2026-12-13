<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name_ms
 * @property string $name_en
 * @property bool $is_epf_eligible
 * @property bool $is_socso_eligible
 * @property bool $is_eis_eligible
 * @property bool $is_leave_eligible
 * @property bool $is_allowance_eligible
 * @property bool $is_active
 * @property-read string $localized_name
 */
class EmploymentType extends Model
{
    use HasAuditColumns, HasLocalizedName, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name_ms',
        'name_en',
        'is_epf_eligible',
        'is_socso_eligible',
        'is_eis_eligible',
        'is_leave_eligible',
        'is_allowance_eligible',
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
            'is_epf_eligible' => 'boolean',
            'is_socso_eligible' => 'boolean',
            'is_eis_eligible' => 'boolean',
            'is_leave_eligible' => 'boolean',
            'is_allowance_eligible' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Employment, $this>
     */
    public function employments(): HasMany
    {
        return $this->hasMany(Employment::class);
    }
}
