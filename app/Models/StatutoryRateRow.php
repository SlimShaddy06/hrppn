<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $statutory_rate_table_id
 * @property string $category
 * @property int $min_salary_sen
 * @property int|null $max_salary_sen
 * @property int|null $employee_rate_bps
 * @property int|null $employer_rate_bps
 * @property int|null $employee_fixed_sen
 * @property int|null $employer_fixed_sen
 */
class StatutoryRateRow extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'statutory_rate_table_id',
        'category',
        'min_salary_sen',
        'max_salary_sen',
        'employee_rate_bps',
        'employer_rate_bps',
        'employee_fixed_sen',
        'employer_fixed_sen',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_salary_sen' => 'integer',
            'max_salary_sen' => 'integer',
            'employee_rate_bps' => 'integer',
            'employer_rate_bps' => 'integer',
            'employee_fixed_sen' => 'integer',
            'employer_fixed_sen' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StatutoryRateTable, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(StatutoryRateTable::class, 'statutory_rate_table_id');
    }
}
