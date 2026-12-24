<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClaimStatus;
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
 * @property int $employment_id
 * @property int $employee_id
 * @property string $claim_no
 * @property string $title
 * @property int $claim_month
 * @property int $claim_year
 * @property int $total_amount_sen
 * @property bool $pay_with_payroll
 * @property int|null $payroll_run_id
 * @property ClaimStatus $status
 * @property Carbon|null $submitted_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_notes
 * @property-read Branch $branch
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read User|null $reviewer
 */
class Claim extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'claim_no',
        'title',
        'claim_month',
        'claim_year',
        'total_amount_sen',
        'pay_with_payroll',
        'payroll_run_id',
        'status',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'decision_notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'claim_month' => 'integer',
            'claim_year' => 'integer',
            'total_amount_sen' => 'integer',
            'pay_with_payroll' => 'boolean',
            'status' => ClaimStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['claim_no', 'title', 'total_amount_sen', 'status', 'reviewed_by', 'payroll_run_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return HasMany<ClaimItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ClaimItem::class);
    }

    public function getPeriodLabelAttribute(): string
    {
        return self::formatPeriodLabel($this->claim_year, $this->claim_month);
    }

    public static function formatPeriodLabel(int $year, int $month): string
    {
        $safeYear = max(2000, $year);
        $safeMonth = max(1, min(12, $month));

        return CarbonImmutable::createFromDate($safeYear, $safeMonth, 1)
            ->locale(app()->getLocale())
            ->translatedFormat('F Y');
    }

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        $options = [];
        for ($month = 1; $month <= 12; $month++) {
            $options[$month] = CarbonImmutable::createFromDate(2026, $month, 1)
                ->locale(app()->getLocale())
                ->translatedFormat('F');
        }

        return $options;
    }
}
