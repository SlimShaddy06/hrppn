<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollLineType;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payroll_run_id
 * @property int $employment_id
 * @property PayrollLineType $type
 * @property string $code
 * @property string $label_ms
 * @property string $label_en
 * @property int $amount_sen
 * @property bool $is_epf_applicable
 * @property bool $is_socso_applicable
 * @property bool $is_eis_applicable
 * @property bool $is_pcb_applicable
 * @property string|null $notes
 * @property-read PayrollRun $payrollRun
 * @property-read Employment $employment
 */
class PayrollAdjustment extends Model
{
    use BelongsToBranch, HasAuditColumns;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'payroll_run_id',
        'employment_id',
        'type',
        'code',
        'label_ms',
        'label_en',
        'amount_sen',
        'is_epf_applicable',
        'is_socso_applicable',
        'is_eis_applicable',
        'is_pcb_applicable',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PayrollLineType::class,
            'amount_sen' => 'integer',
            'is_epf_applicable' => 'boolean',
            'is_socso_applicable' => 'boolean',
            'is_eis_applicable' => 'boolean',
            'is_pcb_applicable' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }
}
