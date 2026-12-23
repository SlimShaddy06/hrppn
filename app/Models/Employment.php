<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\TerminationReason;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use Database\Factories\EmploymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $employee_id
 * @property int $branch_id
 * @property string $staff_no
 * @property int|null $department_id
 * @property int|null $unit_id
 * @property int|null $position_id
 * @property int|null $grade_id
 * @property int $employment_type_id
 * @property int|null $supervisor_employment_id
 * @property int|null $acting_supervisor_employment_id
 * @property Carbon $joined_at
 * @property Carbon|null $probation_ends_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $contract_ends_at
 * @property Carbon|null $retirement_date
 * @property int $current_basic_salary_sen
 * @property EmploymentStatus $status
 * @property bool $is_archived
 * @property Carbon|null $terminated_at
 * @property TerminationReason|null $termination_reason
 * @property string|null $termination_notes
 * @property array<string, mixed>|null $offboarding_checklist
 * @property-read string $formatted_basic_salary
 * @property-read Employee $employee
 * @property-read Department|null $department
 */
class Employment extends Model
{
    /** @use HasFactory<EmploymentFactory> */
    use BelongsToBranch, HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'branch_id',
        'staff_no',
        'department_id',
        'unit_id',
        'position_id',
        'grade_id',
        'employment_type_id',
        'supervisor_employment_id',
        'acting_supervisor_employment_id',
        'joined_at',
        'probation_ends_at',
        'confirmed_at',
        'contract_ends_at',
        'retirement_date',
        'current_basic_salary_sen',
        'status',
        'is_archived',
        'terminated_at',
        'termination_reason',
        'termination_notes',
        'offboarding_checklist',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'date',
            'probation_ends_at' => 'date',
            'confirmed_at' => 'date',
            'contract_ends_at' => 'date',
            'retirement_date' => 'date',
            'terminated_at' => 'date',
            'current_basic_salary_sen' => 'integer',
            'status' => EmploymentStatus::class,
            'termination_reason' => TerminationReason::class,
            'is_archived' => 'boolean',
            'offboarding_checklist' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $employment): void {
            if ($employment->retirement_date === null && $employment->getAttribute('employee_id') !== null) {
                $dob = Employee::query()
                    ->whereKey($employment->employee_id)
                    ->value('date_of_birth');

                if ($dob !== null) {
                    $retirement = MalaysianIcParser::calculateRetirementDate(
                        Carbon::parse($dob)
                    );
                    $employment->retirement_date = Carbon::instance($retirement);
                }
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'branch_id',
                'staff_no',
                'department_id',
                'unit_id',
                'position_id',
                'grade_id',
                'employment_type_id',
                'supervisor_employment_id',
                'acting_supervisor_employment_id',
                'current_basic_salary_sen',
                'status',
                'is_archived',
                'terminated_at',
                'termination_reason',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function getFormattedBasicSalaryAttribute(): string
    {
        return MoneyHelper::formatCents($this->current_basic_salary_sen);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<EmploymentType, $this>
     */
    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_employment_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function actingSupervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'acting_supervisor_employment_id');
    }

    /**
     * @return HasMany<Tp1Declaration, $this>
     */
    public function tp1Declarations(): HasMany
    {
        return $this->hasMany(Tp1Declaration::class);
    }

    public function isSupervisedByUser(User $user): bool
    {
        $supervisorIds = array_values(array_filter([
            $this->supervisor_employment_id,
            $this->acting_supervisor_employment_id,
        ]));

        if ($supervisorIds === []) {
            return false;
        }

        return self::query()
            ->withoutGlobalScope('branch')
            ->whereIn('id', $supervisorIds)
            ->whereHas('employee', fn ($q) => $q->where('user_id', $user->getKey()))
            ->exists();
    }

    /**
     * @return HasMany<ServiceEvent, $this>
     */
    public function serviceEvents(): HasMany
    {
        return $this->hasMany(ServiceEvent::class)->orderByDesc('event_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<SalaryHistory, $this>
     */
    public function salaryHistories(): HasMany
    {
        return $this->hasMany(SalaryHistory::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeSpouse, $this>
     */
    public function spouses(): HasMany
    {
        return $this->hasMany(EmployeeSpouse::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeChild, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(EmployeeChild::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeEmergencyContact, $this>
     */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmployeeEmergencyContact::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeEducation, $this>
     */
    public function educations(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeExperience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(EmployeeExperience::class, 'employee_id', 'employee_id');
    }

    /**
     * @return HasMany<EmployeeAllowance, $this>
     */
    public function allowances(): HasMany
    {
        return $this->hasMany(EmployeeAllowance::class)->orderByDesc('effective_from');
    }

    /**
     * @return HasMany<EmployeeDeduction, $this>
     */
    public function deductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class)->orderByDesc('effective_from');
    }

    /**
     * @return HasMany<PayrollItem, $this>
     */
    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->latest('id');
    }

    /**
     * @return HasMany<LeaveEntitlement, $this>
     */
    public function leaveEntitlements(): HasMany
    {
        return $this->hasMany(LeaveEntitlement::class)->orderByDesc('year');
    }

    /**
     * @return HasMany<LeaveApplication, $this>
     */
    public function leaveApplications(): HasMany
    {
        return $this->hasMany(LeaveApplication::class)->latest('start_date');
    }

    /**
     * @return HasMany<EmployeeTraining, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(EmployeeTraining::class)->orderByDesc('start_date')->orderByDesc('id');
    }

    /**
     * @return HasMany<EmployeeEquipment, $this>
     */
    public function equipments(): HasMany
    {
        return $this->hasMany(EmployeeEquipment::class)->orderByDesc('assigned_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<EmployeeDisciplinaryRecord, $this>
     */
    public function disciplinaryRecords(): HasMany
    {
        return $this->hasMany(EmployeeDisciplinaryRecord::class)->orderByDesc('incident_date')->orderByDesc('id');
    }

    /**
     * @return HasOne<EmploymentPolicySetting, $this>
     */
    public function policySetting(): HasOne
    {
        return $this->hasOne(EmploymentPolicySetting::class);
    }
}
