<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkScheduleType;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property float|null $annual_leave_override_days
 * @property float|null $carry_forward_max_days
 * @property bool|null $leave_prorate_override
 * @property string|null $leave_notes
 * @property bool $claim_eligible
 * @property bool $mileage_claim_eligible
 * @property int|null $monthly_claim_limit_sen
 * @property int|null $annual_claim_limit_sen
 * @property string|null $claim_notes
 * @property WorkScheduleType $work_schedule_type
 * @property string $work_start_time
 * @property string $work_end_time
 * @property int $break_minutes
 * @property int $grace_late_minutes
 * @property bool $overtime_eligible
 * @property bool $timeoff_in_lieu_eligible
 * @property bool $geofence_required
 * @property string|null $timeoff_notes
 * @property bool $allow_mobile_checkin
 * @property bool $allow_ess_profile_update
 * @property bool $notify_payslip_email
 * @property bool $notify_leave_email
 */
class EmploymentPolicySetting extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'annual_leave_override_days',
        'carry_forward_max_days',
        'leave_prorate_override',
        'leave_notes',
        'claim_eligible',
        'mileage_claim_eligible',
        'monthly_claim_limit_sen',
        'annual_claim_limit_sen',
        'claim_notes',
        'work_schedule_type',
        'work_start_time',
        'work_end_time',
        'break_minutes',
        'grace_late_minutes',
        'overtime_eligible',
        'timeoff_in_lieu_eligible',
        'geofence_required',
        'timeoff_notes',
        'allow_mobile_checkin',
        'allow_ess_profile_update',
        'notify_payslip_email',
        'notify_leave_email',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'annual_leave_override_days' => 'float',
            'carry_forward_max_days' => 'float',
            'leave_prorate_override' => 'boolean',
            'claim_eligible' => 'boolean',
            'mileage_claim_eligible' => 'boolean',
            'monthly_claim_limit_sen' => 'integer',
            'annual_claim_limit_sen' => 'integer',
            'work_schedule_type' => WorkScheduleType::class,
            'break_minutes' => 'integer',
            'grace_late_minutes' => 'integer',
            'overtime_eligible' => 'boolean',
            'timeoff_in_lieu_eligible' => 'boolean',
            'geofence_required' => 'boolean',
            'allow_mobile_checkin' => 'boolean',
            'allow_ess_profile_update' => 'boolean',
            'notify_payslip_email' => 'boolean',
            'notify_leave_email' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'annual_leave_override_days',
                'carry_forward_max_days',
                'claim_eligible',
                'monthly_claim_limit_sen',
                'annual_claim_limit_sen',
                'work_schedule_type',
                'work_start_time',
                'work_end_time',
                'overtime_eligible',
                'allow_mobile_checkin',
                'allow_ess_profile_update',
            ])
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
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'annual_leave_override_days' => null,
            'carry_forward_max_days' => null,
            'leave_prorate_override' => null,
            'leave_notes' => null,
            'claim_eligible' => true,
            'mileage_claim_eligible' => true,
            'monthly_claim_limit_rm' => null,
            'annual_claim_limit_rm' => null,
            'claim_notes' => null,
            'work_schedule_type' => WorkScheduleType::Standard->value,
            'work_start_time' => '08:00',
            'work_end_time' => '17:00',
            'break_minutes' => 60,
            'grace_late_minutes' => 15,
            'overtime_eligible' => true,
            'timeoff_in_lieu_eligible' => false,
            'geofence_required' => true,
            'timeoff_notes' => null,
            'allow_mobile_checkin' => true,
            'allow_ess_profile_update' => true,
            'notify_payslip_email' => true,
            'notify_leave_email' => true,
        ];
    }
}
