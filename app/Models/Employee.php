<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BloodType;
use App\Enums\EducationLevel;
use App\Enums\Gender;
use App\Enums\IcColor;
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
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $full_name
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $ic_no
 * @property string|null $ic_no_hash
 * @property string|null $old_ic_no
 * @property IcColor|null $ic_color
 * @property string|null $passport_no
 * @property Carbon|null $date_of_birth
 * @property string|null $place_of_birth
 * @property Gender|null $gender
 * @property string|null $race
 * @property string|null $religion
 * @property BloodType|null $blood_type
 * @property EducationLevel|null $education_level
 * @property MaritalStatus|null $marital_status
 * @property int|null $family_members_count
 * @property string $nationality
 * @property string|null $permanent_address
 * @property string|null $correspondence_address
 * @property string|null $phone
 * @property string|null $personal_email
 * @property string|null $photo_path
 * @property string|null $photo_data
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
        'first_name',
        'last_name',
        'ic_no',
        'ic_no_hash',
        'old_ic_no',
        'ic_color',
        'passport_no',
        'date_of_birth',
        'place_of_birth',
        'gender',
        'race',
        'religion',
        'blood_type',
        'education_level',
        'marital_status',
        'family_members_count',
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
        'photo_data',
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
            'ic_color' => IcColor::class,
            'gender' => Gender::class,
            'blood_type' => BloodType::class,
            'education_level' => EducationLevel::class,
            'marital_status' => MaritalStatus::class,
            'family_members_count' => 'integer',
            'pcb_category' => PcbCategory::class,
            'has_zakat' => 'boolean',
            'zakat_amount_sen' => 'integer',
            'epf_employee_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $employee): void {
            $firstName = trim((string) ($employee->first_name ?? ''));
            $lastName = trim((string) ($employee->last_name ?? ''));

            if ($firstName !== '' || $lastName !== '') {
                $combined = trim($firstName.' '.$lastName);
                if (blank($employee->full_name) || ($employee->isDirty(['first_name', 'last_name']) && ! $employee->isDirty('full_name'))) {
                    $employee->full_name = $combined;
                }
            } elseif (filled($employee->full_name)) {
                [$splitFirst, $splitLast] = self::splitFullName($employee->full_name);
                $employee->first_name = $splitFirst;
                $employee->last_name = $splitLast;
            }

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

            if ($employee->isDirty('photo_path')) {
                $photoPath = $employee->photo_path;
                if (blank($photoPath)) {
                    $employee->photo_data = null;
                } elseif (Storage::disk('public')->exists((string) $photoPath)) {
                    $bytes = Storage::disk('public')->get((string) $photoPath);
                    if (is_string($bytes) && $bytes !== '' && strlen($bytes) <= 524288) {
                        $employee->photo_data = base64_encode($bytes);
                    }
                }
            }
        });
    }

    public function ensurePhotoExistsOnDisk(): void
    {
        if (blank($this->photo_path)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists((string) $this->photo_path)) {
            return;
        }

        $photoData = array_key_exists('photo_data', $this->attributes)
            ? $this->photo_data
            : self::query()->withoutGlobalScope('branch')->whereKey($this->getKey())->value('photo_data');

        if (blank($photoData)) {
            return;
        }

        $bytes = base64_decode((string) $photoData, true);
        if (is_string($bytes) && $bytes !== '') {
            $disk->put((string) $this->photo_path, $bytes, 'public');
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'full_name',
                'first_name',
                'last_name',
                'old_ic_no',
                'ic_color',
                'place_of_birth',
                'blood_type',
                'education_level',
                'family_members_count',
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

    /**
     * @return HasMany<EmployeeTraining, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(EmployeeTraining::class);
    }

    /**
     * @return HasMany<EmployeeEquipment, $this>
     */
    public function equipments(): HasMany
    {
        return $this->hasMany(EmployeeEquipment::class);
    }

    /**
     * @return HasMany<EmployeeDisciplinaryRecord, $this>
     */
    public function disciplinaryRecords(): HasMany
    {
        return $this->hasMany(EmployeeDisciplinaryRecord::class);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function splitFullName(?string $fullName): array
    {
        $normalized = preg_replace('/\s+/', ' ', trim((string) $fullName)) ?? '';
        if ($normalized === '') {
            return [null, null];
        }

        $parts = explode(' ', $normalized, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    /**
     * @return array<string, string>
     */
    public static function raceOptions(?string $currentValue = null): array
    {
        $options = [
            'Melayu' => __('hrppn.enums.race.melayu'),
            'Cina' => __('hrppn.enums.race.cina'),
            'India' => __('hrppn.enums.race.india'),
            'Bumiputera Sabah' => __('hrppn.enums.race.bumiputera_sabah'),
            'Bumiputera Sarawak' => __('hrppn.enums.race.bumiputera_sarawak'),
            'Lain-lain' => __('hrppn.enums.race.other'),
        ];

        if (filled($currentValue) && ! array_key_exists($currentValue, $options)) {
            $options[$currentValue] = $currentValue;
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function religionOptions(?string $currentValue = null): array
    {
        $options = [
            'Islam' => __('hrppn.enums.religion.islam'),
            'Buddha' => __('hrppn.enums.religion.buddha'),
            'Hindu' => __('hrppn.enums.religion.hindu'),
            'Kristian' => __('hrppn.enums.religion.kristian'),
            'Sikh' => __('hrppn.enums.religion.sikh'),
            'Lain-lain' => __('hrppn.enums.religion.other'),
        ];

        if (filled($currentValue) && ! array_key_exists($currentValue, $options)) {
            $options[$currentValue] = $currentValue;
        }

        return $options;
    }
}
