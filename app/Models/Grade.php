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
 * @property int|null $min_salary_sen
 * @property int|null $max_salary_sen
 * @property int|null $kgt_sen
 * @property int $sort_order
 * @property bool $is_active
 * @property-read string $localized_name
 */
class Grade extends Model
{
    use HasAuditColumns, HasLocalizedName, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name_ms',
        'name_en',
        'min_salary_sen',
        'max_salary_sen',
        'kgt_sen',
        'sort_order',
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
            'min_salary_sen' => 'integer',
            'max_salary_sen' => 'integer',
            'kgt_sen' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * @return HasMany<Employment, $this>
     */
    public function employments(): HasMany
    {
        return $this->hasMany(Employment::class);
    }
}
