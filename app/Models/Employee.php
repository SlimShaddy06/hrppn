<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Models\Concerns\HasAuditColumns;
use App\Support\MalaysianIcParser;
use Database\Factories\EmployeeFactory;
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
 * @property int|null $user_id
 * @property string $full_name
 * @property string|null $ic_no
 * @property string|null $ic_no_hash
 * @property string|null $passport_no
 * @property Carbon|null $date_of_birth
 * @property Gender|null $gender
 * @property string|null $race
 * @property string|null $religion
 * @property MaritalStatus|null $marital_status
 * @property string $nationality
 * @property string|null $permanent_address
 * @property string|null $correspondence_address
 * @property string|null $phone
 * @property string|null $personal_email
 * @property string|null $photo_path
 * @property string|null $epf_no
 * @property string|null $socso_no
 * @property string|null $income_tax_no
 * @property PcbCategory|null $pcb_category
 * @property bool $has_zakat
 * @property int $zakat_amount_sen
 * @property float|null $epf_employee_rate
 * @property string|null $bank_name
 * @property string|null $bank_account_no
 * @property-read string $masked_ic
 * @property-read string $masked_bank_account
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'full_name',
        'ic_no',
        'ic_no_hash',
        'passport_no',
        'date_of_birth',
        'gender',
        'race',
        'religion',
        'marital_status',
        'nationality',
        'permanent_address',
        'correspondence_address',
        'phone',
        'personal_email',
        'photo_path',
        'epf_no',
        'socso_no',
        'income_tax_no',
        'pcb_category',
        'has_zakat',
        'zakat_amount_sen',
        'epf_employee_rate',
        'bank_name',
        'bank_account_no',
        'created_by',
        'updated_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'ic_no',
        'ic_no_hash',
        'passport_no',
        'income_tax_no',
        'bank_account_no',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ic_no' => 'encrypted',
            'passport_no' => 'encrypted',
            'income_tax_no' => 'encrypted',
            'bank_account_no' => 'encrypted',
            'date_of_birth' => 'date',
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'pcb_category' => PcbCategory::class,
            'has_zakat' => 'boolean',
            'zakat_amount_sen' => 'integer',
            'epf_employee_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $employee): void {
            if (filled($employee->ic_no)) {
                $normalized = MalaysianIcParser::normalize($employee->ic_no);
                $employee->ic_no = MalaysianIcParser::format($normalized);
                $employee->ic_no_hash = MalaysianIcParser::hash($normalized);

                if ($employee->date_of_birth === null) {
                    $dob = MalaysianIcParser::extractDateOfBirth($normalized);
                    if ($dob !== null) {
                        $employee->date_of_birth = Carbon::instance($dob);
                    }
                }

                if ($employee->gender === null) {
                    $gender = MalaysianIcParser::extractGender($normalized);
                    if ($gender !== null) {
                        $employee->gender = $gender;
                    }
                }
            } else {
                $employee->ic_no_hash = null;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'full_name',
                'photo_path',
                'marital_status',
                'phone',
                'personal_email',
                'permanent_address',
                'correspondence_address',
                'epf_no',
                'socso_no',
                'pcb_category',
                'has_zakat',
                'zakat_amount_sen',
                'epf_employee_rate',
                'bank_name',
                'bank_account_no',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function getMaskedIcAttribute(): string
    {
        return MalaysianIcParser::maskIc($this->ic_no);
    }

    public function getMaskedBankAccountAttribute(): string
    {
        return MalaysianIcParser::maskAccountNo($this->bank_account_no);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Employment, $this>
     */
    public function employments(): HasMany
    {
        return $this->hasMany(Employment::class);
    }

    /**
     * @return HasOne<Employment, $this>
     */
    public function activeEmployment(): HasOne
    {
        return $this->hasOne(Employment::class)
            ->where('is_archived', false)
            ->latestOfMany('joined_at');
    }

    /**
     * @return HasMany<EmployeeSpouse, $this>
     */
    public function spouses(): HasMany
    {
        return $this->hasMany(EmployeeSpouse::class);
    }

    /**
     * @return HasMany<EmployeeChild, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(EmployeeChild::class);
    }

    /**
     * @return HasMany<EmployeeEmergencyContact, $this>
     */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmployeeEmergencyContact::class);
    }

    /**
     * @return HasMany<EmployeeEducation, $this>
     */
    public function educations(): HasMany
    {
        return $this->hasMany(EmployeeEducation::class);
    }

    /**
     * @return HasMany<EmployeeExperience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(EmployeeExperience::class);
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * @return HasMany<ServiceEvent, $this>
     */
    public function serviceEvents(): HasMany
    {
        return $this->hasMany(ServiceEvent::class);
    }
}
