<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollLineType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payroll_item_id
 * @property int|null $employee_deduction_id
 * @property PayrollLineType $type
 * @property string $code
 * @property string $label_ms
 * @property string $label_en
 * @property int $amount_sen
 * @property int $sort_order
 */
class PayrollItemLine extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'payroll_item_id',
        'employee_deduction_id',
        'type',
        'code',
        'label_ms',
        'label_en',
        'amount_sen',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PayrollLineType::class,
            'amount_sen' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PayrollItem, $this>
     */
    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class);
    }

    /**
     * @return BelongsTo<EmployeeDeduction, $this>
     */
    public function employeeDeduction(): BelongsTo
    {
        return $this->belongsTo(EmployeeDeduction::class);
    }
}
