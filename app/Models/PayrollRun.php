<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $year
 * @property int $month
 * @property PayrollRunType $run_type
 * @property string $period_label
 * @property Carbon $pay_date
 * @property PayrollStatus $status
 * @property int $total_employees
 * @property int $total_gross_sen
 * @property int $total_deductions_sen
 * @property int $total_net_sen
 * @property int $total_employer_contributions_sen
 * @property string|null $notes
 * @property string|null $batch_id
 * @property Carbon|null $computed_at
 * @property int|null $computed_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $locked_at
 */
class PayrollRun extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'year',
        'month',
        'run_type',
        'period_label',
        'pay_date',
        'status',
        'total_employees',
        'total_gross_sen',
        'total_deductions_sen',
        'total_net_sen',
        'total_employer_contributions_sen',
        'notes',
        'batch_id',
        'computed_at',
        'computed_by',
        'approved_by',
        'approved_at',
        'locked_at',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'run_type' => PayrollRunType::class,
            'pay_date' => 'date',
            'status' => PayrollStatus::class,
            'total_employees' => 'integer',
            'total_gross_sen' => 'integer',
            'total_deductions_sen' => 'integer',
            'total_net_sen' => 'integer',
            'total_employer_contributions_sen' => 'integer',
            'computed_at' => 'datetime',
            'approved_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PayrollRun $run): void {
            if ($run->getAttribute('run_type') === null) {
                $run->run_type = PayrollRunType::Regular;
            }

            if ($run->getAttribute('period_label') === null || $run->getAttribute('period_label') === '') {
                $baseLabel = CarbonImmutable::createFromDate($run->year, $run->month, 1)
                    ->locale('ms')
                    ->translatedFormat('F Y');
                $run->period_label = $run->run_type !== PayrollRunType::Regular
                    ? $baseLabel.' ('.$run->run_type->getLabel().')'
                    : $baseLabel;
            }

            if ($run->getAttribute('pay_date') === null) {
                $run->pay_date = Carbon::createFromDate($run->year, $run->month, 1)->endOfMonth();
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'pay_date', 'total_employees', 'total_gross_sen', 'total_net_sen', 'approved_by', 'locked_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function isLocked(): bool
    {
        return $this->status === PayrollStatus::Locked;
    }

    public function isPublishedToStaff(): bool
    {
        return in_array($this->status, [PayrollStatus::Approved, PayrollStatus::Locked], true);
    }

    /**
     * @return HasMany<PayrollItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderBy('staff_no');
    }

    /**
     * @return HasMany<PayrollAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function computer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
