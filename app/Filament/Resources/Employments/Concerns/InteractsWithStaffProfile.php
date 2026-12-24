<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Concerns;

use App\Enums\BloodType;
use App\Enums\EducationLevel;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\IcColor;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\SystemRole;
use App\Enums\WorkScheduleType;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Filament\Resources\Employments\Support\OrganizationQuickSelect;
use App\Models\ClaimType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentPolicySetting;
use App\Models\EmploymentType;
use App\Models\LeaveEntitlement;
use App\Models\LeavePolicy;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\EmployeePhotoOptimizer;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\Permission\PermissionRegistrar;

trait InteractsWithStaffProfile
{
    #[Url(as: 'section')]
    public string $activeSection = 'personal';

    public function setActiveSection(string $section): void
    {
        if (array_key_exists($section, $this->getStaffSections())) {
            $this->activeSection = $section;
        }
    }

    /**
     * @return array<string, array{label: string, heading: string, description: string, icon: string, has_form: bool}>
     */
    public function getStaffSections(): array
    {
        return [
            'personal' => [
                'label' => __('hrppn.resources.employment.tabs.personal'),
                'heading' => __('hrppn.resources.employment.sections.personal'),
                'description' => __('hrppn.resources.employment.sections.personal_desc'),
                'icon' => 'heroicon-o-user-circle',
                'has_form' => true,
            ],
            'employment' => [
                'label' => __('hrppn.resources.employment.tabs.employment'),
                'heading' => __('hrppn.resources.employment.sections.employment'),
                'description' => __('hrppn.resources.employment.sections.employment_desc'),
                'icon' => 'heroicon-o-briefcase',
                'has_form' => true,
            ],
            'contact' => [
                'label' => __('hrppn.resources.employment.tabs.contact'),
                'heading' => __('hrppn.resources.employment.sections.contact'),
                'description' => __('hrppn.resources.employment.sections.contact_desc'),
                'icon' => 'heroicon-o-identification',
                'has_form' => true,
            ],
            'family_detail' => [
                'label' => __('hrppn.resources.employment.tabs.family_detail'),
                'heading' => __('hrppn.resources.employment.sections.family_detail'),
                'description' => __('hrppn.resources.employment.sections.family_detail_desc'),
                'icon' => 'heroicon-o-users',
                'has_form' => false,
            ],
            'compensation' => [
                'label' => __('hrppn.resources.employment.tabs.compensation'),
                'heading' => __('hrppn.resources.employment.sections.compensation'),
                'description' => __('hrppn.resources.employment.sections.compensation_desc'),
                'icon' => 'heroicon-o-wallet',
                'has_form' => true,
            ],
            'documents' => [
                'label' => __('hrppn.resources.employment.tabs.documents'),
                'heading' => __('hrppn.resources.employment.sections.documents'),
                'description' => __('hrppn.resources.employment.sections.documents_desc'),
                'icon' => 'heroicon-o-folder',
                'has_form' => false,
            ],
            'career_progress' => [
                'label' => __('hrppn.resources.employment.tabs.career_progress'),
                'heading' => __('hrppn.resources.employment.sections.career_progress'),
                'description' => __('hrppn.resources.employment.sections.career_progress_desc'),
                'icon' => 'heroicon-o-document-text',
                'has_form' => false,
            ],
            'training_certificate' => [
                'label' => __('hrppn.resources.employment.tabs.training_certificate'),
                'heading' => __('hrppn.resources.employment.sections.training_certificate'),
                'description' => __('hrppn.resources.employment.sections.training_certificate_desc'),
                'icon' => 'heroicon-o-academic-cap',
                'has_form' => false,
            ],
            'equipment' => [
                'label' => __('hrppn.resources.employment.tabs.equipment'),
                'heading' => __('hrppn.resources.employment.sections.equipment'),
                'description' => __('hrppn.resources.employment.sections.equipment_desc'),
                'icon' => 'heroicon-o-computer-desktop',
                'has_form' => false,
            ],
            'leave_policy' => [
                'label' => __('hrppn.resources.employment.tabs.leave_policy'),
                'heading' => __('hrppn.resources.employment.sections.leave_policy'),
                'description' => __('hrppn.resources.employment.sections.leave_policy_desc'),
                'icon' => 'heroicon-o-calendar-days',
                'has_form' => true,
            ],
            'claim_policy' => [
                'label' => __('hrppn.resources.employment.tabs.claim_policy'),
                'heading' => __('hrppn.resources.employment.sections.claim_policy'),
                'description' => __('hrppn.resources.employment.sections.claim_policy_desc'),
                'icon' => 'heroicon-o-banknotes',
                'has_form' => true,
            ],
            'timeoff_policy' => [
                'label' => __('hrppn.resources.employment.tabs.timeoff_policy'),
                'heading' => __('hrppn.resources.employment.sections.timeoff_policy'),
                'description' => __('hrppn.resources.employment.sections.timeoff_policy_desc'),
                'icon' => 'heroicon-o-clock',
                'has_form' => true,
            ],
            'disciplinary' => [
                'label' => __('hrppn.resources.employment.tabs.disciplinary'),
                'heading' => __('hrppn.resources.employment.sections.disciplinary'),
                'description' => __('hrppn.resources.employment.sections.disciplinary_desc'),
                'icon' => 'heroicon-o-exclamation-triangle',
                'has_form' => false,
            ],
            'app_setting' => [
                'label' => __('hrppn.resources.employment.tabs.app_setting'),
                'heading' => __('hrppn.resources.employment.sections.app_setting'),
                'description' => __('hrppn.resources.employment.sections.app_setting_desc'),
                'icon' => 'heroicon-o-adjustments-horizontal',
                'has_form' => true,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function getFormSectionKeys(): array
    {
        return array_keys(array_filter(
            $this->getStaffSections(),
            static fn (array $item): bool => $item['has_form'],
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fillStaffProfileFormData(array $data, bool $maskSensitive = false): array
    {
        /** @var Employment $record */
        $record = $this->record;
        $employee = $record->employee;
        $employee->ensurePhotoExistsOnDisk();
        $canViewSensitive = ! $maskSensitive || EmploymentResource::canViewUnmaskedSensitiveData();

        [$fallbackFirst, $fallbackLast] = Employee::splitFullName($employee->full_name);

        $firstName = $employee->first_name ?? $fallbackFirst;
        $lastName = $employee->last_name ?? $fallbackLast;

        $computedFamilyCount = $employee->family_members_count
            ?? ($employee->spouses()->count() + $employee->children()->count());

        $data['current_basic_salary_rm'] = MoneyHelper::toRinggitString($record->current_basic_salary_sen);
        $data['employee_data'] = [
            'photo_path' => $employee->photo_path,
            'full_name' => $employee->full_name,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'ic_no' => $employee->ic_no,
            'old_ic_no' => $employee->old_ic_no,
            'ic_color' => $employee->ic_color?->value,
            'passport_no' => $canViewSensitive ? $employee->passport_no : (filled($employee->passport_no) ? '••••••••' : null),
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'place_of_birth' => $employee->place_of_birth,
            'gender' => $employee->gender?->value,
            'race' => $employee->race,
            'religion' => $employee->religion,
            'blood_type' => $employee->blood_type?->value,
            'education_level' => $employee->education_level?->value,
            'marital_status' => $employee->marital_status?->value,
            'family_members_count' => $computedFamilyCount,
            'nationality' => $employee->nationality,
            'phone' => $employee->phone,
            'personal_email' => $employee->personal_email,
            'permanent_address' => $employee->permanent_address,
            'correspondence_address' => $employee->correspondence_address,
            'epf_no' => $employee->epf_no,
            'socso_no' => $employee->socso_no,
            'income_tax_no' => $canViewSensitive ? $employee->income_tax_no : '••••••••',
            'pcb_category' => $employee->pcb_category?->value,
            'has_zakat' => $employee->has_zakat,
            'zakat_amount_rm' => MoneyHelper::toRinggitString($employee->zakat_amount_sen),
            'epf_employee_rate' => $employee->epf_employee_rate,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $canViewSensitive ? $employee->bank_account_no : $employee->masked_bank_account,
        ];

        $policy = $record->policySetting;
        $defaults = EmploymentPolicySetting::defaults();

        $data['policy_data'] = [
            'annual_leave_override_days' => $policy?->annual_leave_override_days ?? $defaults['annual_leave_override_days'],
            'carry_forward_max_days' => $policy?->carry_forward_max_days ?? $defaults['carry_forward_max_days'],
            'leave_prorate_override' => $policy?->leave_prorate_override,
            'leave_notes' => $policy?->leave_notes,
            'claim_eligible' => $policy !== null ? $policy->claim_eligible : $defaults['claim_eligible'],
            'mileage_claim_eligible' => $policy !== null ? $policy->mileage_claim_eligible : $defaults['mileage_claim_eligible'],
            'monthly_claim_limit_rm' => $policy?->monthly_claim_limit_sen !== null
                ? MoneyHelper::toRinggitString($policy->monthly_claim_limit_sen)
                : null,
            'annual_claim_limit_rm' => $policy?->annual_claim_limit_sen !== null
                ? MoneyHelper::toRinggitString($policy->annual_claim_limit_sen)
                : null,
            'claim_notes' => $policy?->claim_notes,
            'work_schedule_type' => $policy?->work_schedule_type?->value ?? $defaults['work_schedule_type'],
            'work_start_time' => $policy?->work_start_time ?? $defaults['work_start_time'],
            'work_end_time' => $policy?->work_end_time ?? $defaults['work_end_time'],
            'break_minutes' => $policy !== null ? $policy->break_minutes : $defaults['break_minutes'],
            'grace_late_minutes' => $policy !== null ? $policy->grace_late_minutes : $defaults['grace_late_minutes'],
            'overtime_eligible' => $policy !== null ? $policy->overtime_eligible : $defaults['overtime_eligible'],
            'timeoff_in_lieu_eligible' => $policy !== null ? $policy->timeoff_in_lieu_eligible : $defaults['timeoff_in_lieu_eligible'],
            'geofence_required' => $policy !== null ? $policy->geofence_required : $defaults['geofence_required'],
            'timeoff_notes' => $policy?->timeoff_notes,
            'allow_mobile_checkin' => $policy !== null ? $policy->allow_mobile_checkin : $defaults['allow_mobile_checkin'],
            'allow_ess_profile_update' => $policy !== null ? $policy->allow_ess_profile_update : $defaults['allow_ess_profile_update'],
            'notify_payslip_email' => $policy !== null ? $policy->notify_payslip_email : $defaults['notify_payslip_email'],
            'notify_leave_email' => $policy !== null ? $policy->notify_leave_email : $defaults['notify_leave_email'],
        ];

        $user = $employee->user;
        $data['app_setting_data'] = [
            'user_locale' => $user instanceof User ? ($user->locale ?? 'ms') : 'ms',
            'user_is_active' => $user instanceof User ? (bool) $user->is_active : false,
        ];

        return $data;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->gap(false)
            ->components([
                $this->buildPersonalSection()->columnSpanFull()->gap(),
                $this->buildEmploymentSection()->columnSpanFull()->gap(),
                $this->buildContactSection()->columnSpanFull()->gap(),
                $this->buildCompensationSection()->columnSpanFull()->gap(),
                $this->buildLeavePolicySection()->columnSpanFull()->gap(),
                $this->buildClaimPolicySection()->columnSpanFull()->gap(),
                $this->buildTimeoffPolicySection()->columnSpanFull()->gap(),
                $this->buildAppSettingSection()->columnSpanFull()->gap(),
            ]);
    }

    protected function buildPersonalSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    FileUpload::make('employee_data.photo_path')
                        ->label(__('hrppn.resources.employment.fields.photo'))
                        ->disk('public')
                        ->directory('employee-photos')
                        ->image()
                        ->imageEditor()
                        ->imageEditorAspectRatios(['1:1'])
                        ->imagePreviewHeight('168')
                        ->alignStart()
                        ->maxSize(51200)
                        ->columnSpanFull()
                        ->extraAttributes(['class' => 'hrppn-square-photo-upload'])
                        ->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
                            $optimizedPath = EmployeePhotoOptimizer::storeOptimized(
                                file: $file,
                                disk: $component->getDiskName(),
                                directory: (string) $component->getDirectory(),
                            );

                            if ($optimizedPath !== null) {
                                return $optimizedPath;
                            }

                            return $component->saveUploadedFile($file);
                        }),

                    TextInput::make('employee_data.first_name')
                        ->label(__('hrppn.resources.employment.fields.first_name'))
                        ->required()
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $combined = trim(((string) $state).' '.((string) $get('employee_data.last_name')));
                            if ($combined !== '') {
                                $set('employee_data.full_name', $combined);
                            }
                        }),

                    TextInput::make('employee_data.last_name')
                        ->label(__('hrppn.resources.employment.fields.last_name'))
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $combined = trim(((string) $get('employee_data.first_name')).' '.((string) $state));
                            if ($combined !== '') {
                                $set('employee_data.full_name', $combined);
                            }
                        }),

                    TextInput::make('employee_data.ic_no')
                        ->label(__('hrppn.resources.employment.fields.ic_no'))
                        ->placeholder('900512-11-5123')
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if ($state === null || $state === '') {
                                return;
                            }

                            $dob = MalaysianIcParser::extractDateOfBirth($state);
                            if ($dob !== null) {
                                $set('employee_data.date_of_birth', $dob->toDateString());
                                $set('retirement_date', MalaysianIcParser::calculateRetirementDate($dob)->toDateString());
                            }

                            $gender = MalaysianIcParser::extractGender($state);
                            if ($gender !== null) {
                                $set('employee_data.gender', $gender->value);
                            }
                        }),

                    DatePicker::make('employee_data.date_of_birth')
                        ->label(__('hrppn.resources.employment.fields.date_of_birth'))
                        ->displayFormat('d/m/Y')
                        ->placeholder('dd-----yyyy'),

                    TextInput::make('employee_data.old_ic_no')
                        ->label(__('hrppn.resources.employment.fields.old_ic_no'))
                        ->maxLength(40),

                    Select::make('employee_data.ic_color')
                        ->label(__('hrppn.resources.employment.fields.ic_color'))
                        ->options(IcColor::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('employee_data.place_of_birth')
                        ->label(__('hrppn.resources.employment.fields.place_of_birth'))
                        ->maxLength(120),

                    Select::make('employee_data.gender')
                        ->label(__('hrppn.resources.employment.fields.gender'))
                        ->options(Gender::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('employee_data.race')
                        ->label(__('hrppn.resources.employment.fields.race'))
                        ->options(fn (): array => Employee::raceOptions($this->getRecord()?->employee?->race))
                        ->searchable()
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('employee_data.religion')
                        ->label(__('hrppn.resources.employment.fields.religion'))
                        ->options(fn (): array => Employee::religionOptions($this->getRecord()?->employee?->religion))
                        ->searchable()
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('employee_data.blood_type')
                        ->label(__('hrppn.resources.employment.fields.blood_type'))
                        ->options(BloodType::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('employee_data.education_level')
                        ->label(__('hrppn.resources.employment.fields.education_level'))
                        ->options(EducationLevel::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('employee_data.marital_status')
                        ->label(__('hrppn.resources.employment.fields.marital_status'))
                        ->options(MaritalStatus::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('employee_data.family_members_count')
                        ->label(__('hrppn.resources.employment.fields.family_members_count'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(99)
                        ->default(0)
                        ->helperText(__('hrppn.resources.employment.helpers.family_members_auto')),

                    TextInput::make('employee_data.nationality')
                        ->label(__('hrppn.resources.employment.fields.nationality'))
                        ->default('Malaysia')
                        ->maxLength(60),

                    TextInput::make('employee_data.passport_no')
                        ->label(__('hrppn.resources.employment.fields.passport_no'))
                        ->maxLength(60),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'personal'",
                'x-cloak' => true,
            ]);
    }

    protected function buildEmploymentSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('staff_no')
                        ->label(__('hrppn.resources.employment.fields.staff_no'))
                        ->maxLength(40)
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                        ),

                    Select::make('status')
                        ->label(__('hrppn.resources.employment.fields.status'))
                        ->options(EmploymentStatus::options())
                        ->default(EmploymentStatus::Active->value)
                        ->required(),

                    TextEntry::make('branch_display')
                        ->label(__('hrppn.resources.employment.fields.branch'))
                        ->badge()
                        ->color('primary')
                        ->state(fn (?Employment $record): string => $record instanceof Employment ? "{$record->branch->code} — {$record->branch->name}" : '-'),

                    Select::make('employment_type_id')
                        ->label(__('hrppn.resources.employment.fields.employment_type'))
                        ->relationship('employmentType', 'name_ms')
                        ->getOptionLabelFromRecordUsing(fn (EmploymentType $record): string => $record->localized_name)
                        ->searchable(['name_ms', 'name_en'])
                        ->preload()
                        ->required(),

                    OrganizationQuickSelect::configureDepartmentSelect(
                        Select::make('department_id')
                            ->label(__('hrppn.resources.employment.fields.department'))
                            ->relationship('department', 'name_ms')
                            ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->localized_name)
                            ->searchable(['name_ms', 'name_en'])
                            ->preload()
                            ->live(),
                    ),

                    Select::make('unit_id')
                        ->label(__('hrppn.resources.employment.fields.unit'))
                        ->relationship(
                            name: 'unit',
                            titleAttribute: 'name_ms',
                            modifyQueryUsing: fn (Builder $query, Get $get): Builder => filled($get('department_id'))
                                ? $query->where('department_id', $get('department_id'))
                                : $query,
                        )
                        ->getOptionLabelFromRecordUsing(fn (Unit $record): string => $record->localized_name)
                        ->searchable(['name_ms', 'name_en'])
                        ->preload(),

                    OrganizationQuickSelect::configurePositionSelect(
                        Select::make('position_id')
                            ->label(__('hrppn.resources.employment.fields.position'))
                            ->relationship('position', 'name_ms')
                            ->getOptionLabelFromRecordUsing(fn (Position $record): string => $record->localized_name)
                            ->searchable(['name_ms', 'name_en'])
                            ->preload(),
                    ),

                    Select::make('grade_id')
                        ->label(__('hrppn.resources.employment.fields.grade'))
                        ->relationship('grade', 'code')
                        ->searchable()
                        ->preload(),

                    DatePicker::make('joined_at')
                        ->label(__('hrppn.resources.employment.fields.joined_at'))
                        ->displayFormat('d/m/Y')
                        ->required(),

                    DatePicker::make('probation_ends_at')
                        ->label(__('hrppn.resources.employment.fields.probation_ends_at'))
                        ->displayFormat('d/m/Y'),

                    DatePicker::make('confirmed_at')
                        ->label(__('hrppn.resources.employment.fields.confirmed_at'))
                        ->displayFormat('d/m/Y'),

                    DatePicker::make('contract_ends_at')
                        ->label(__('hrppn.resources.employment.fields.contract_ends_at'))
                        ->displayFormat('d/m/Y'),

                    DatePicker::make('retirement_date')
                        ->label(__('hrppn.resources.employment.fields.retirement_date'))
                        ->displayFormat('d/m/Y'),

                    Select::make('supervisor_employment_id')
                        ->label(__('hrppn.resources.employment.fields.supervisor'))
                        ->relationship('supervisor', 'staff_no')
                        ->searchable(),

                    Select::make('acting_supervisor_employment_id')
                        ->label(__('hrppn.resources.employment.fields.acting_supervisor'))
                        ->relationship('actingSupervisor', 'staff_no')
                        ->searchable(),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'employment'",
                'x-cloak' => true,
            ]);
    }

    protected function buildContactSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('employee_data.phone')
                        ->label(__('hrppn.resources.employment.fields.phone'))
                        ->tel()
                        ->maxLength(50),

                    TextInput::make('employee_data.personal_email')
                        ->label(__('hrppn.resources.employment.fields.personal_email'))
                        ->email()
                        ->maxLength(255),

                    Textarea::make('employee_data.permanent_address')
                        ->label(__('hrppn.resources.employment.fields.permanent_address'))
                        ->rows(3),

                    Textarea::make('employee_data.correspondence_address')
                        ->label(__('hrppn.resources.employment.fields.correspondence_address'))
                        ->rows(3),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'contact'",
                'x-cloak' => true,
            ]);
    }

    protected function buildCompensationSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('current_basic_salary_rm')
                        ->label(__('hrppn.resources.employment.fields.current_basic_salary_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->minValue(0)
                        ->disabled(),

                    TextInput::make('employee_data.bank_name')
                        ->label(__('hrppn.resources.employment.fields.bank_name'))
                        ->maxLength(100),

                    TextInput::make('employee_data.bank_account_no')
                        ->label(__('hrppn.resources.employment.fields.bank_account_no'))
                        ->maxLength(60),

                    TextInput::make('employee_data.epf_no')
                        ->label(__('hrppn.resources.employment.fields.epf_no'))
                        ->maxLength(50),

                    TextInput::make('employee_data.socso_no')
                        ->label(__('hrppn.resources.employment.fields.socso_no'))
                        ->maxLength(50),

                    TextInput::make('employee_data.income_tax_no')
                        ->label(__('hrppn.resources.employment.fields.income_tax_no'))
                        ->maxLength(60),

                    Select::make('employee_data.pcb_category')
                        ->label(__('hrppn.resources.employment.fields.pcb_category'))
                        ->options(PcbCategory::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('employee_data.epf_employee_rate')
                        ->label(__('hrppn.resources.employment.fields.epf_employee_rate'))
                        ->numeric()
                        ->suffix('%')
                        ->minValue(0)
                        ->maxValue(100),

                    Toggle::make('employee_data.has_zakat')
                        ->label(__('hrppn.resources.employment.fields.has_zakat'))
                        ->default(false),

                    TextInput::make('employee_data.zakat_amount_rm')
                        ->label(__('hrppn.resources.employment.fields.zakat_amount_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->minValue(0)
                        ->default('0.00'),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'compensation'",
                'x-cloak' => true,
            ]);
    }

    protected function buildLeavePolicySection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('policy_data.annual_leave_override_days')
                        ->label(__('hrppn.resources.employment.policies.annual_leave_override_days'))
                        ->numeric()
                        ->minValue(0)
                        ->step(0.5)
                        ->helperText(__('hrppn.resources.employment.policies.annual_leave_override_hint')),

                    TextInput::make('policy_data.carry_forward_max_days')
                        ->label(__('hrppn.resources.employment.policies.carry_forward_max_days'))
                        ->numeric()
                        ->minValue(0)
                        ->step(0.5),

                    Select::make('policy_data.leave_prorate_override')
                        ->label(__('hrppn.resources.employment.policies.leave_prorate_override'))
                        ->options([
                            '1' => __('hrppn.common.yes'),
                            '0' => __('hrppn.common.no'),
                        ])
                        ->placeholder(__('hrppn.resources.employment.policies.leave_prorate_default')),

                    Textarea::make('policy_data.leave_notes')
                        ->label(__('hrppn.resources.employment.policies.leave_notes'))
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'leave_policy'",
                'x-cloak' => true,
            ]);
    }

    protected function buildClaimPolicySection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    Toggle::make('policy_data.claim_eligible')
                        ->label(__('hrppn.resources.employment.policies.claim_eligible'))
                        ->default(true),

                    Toggle::make('policy_data.mileage_claim_eligible')
                        ->label(__('hrppn.resources.employment.policies.mileage_claim_eligible'))
                        ->default(true),

                    TextInput::make('policy_data.monthly_claim_limit_rm')
                        ->label(__('hrppn.resources.employment.policies.monthly_claim_limit_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->minValue(0),

                    TextInput::make('policy_data.annual_claim_limit_rm')
                        ->label(__('hrppn.resources.employment.policies.annual_claim_limit_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->minValue(0),

                    Textarea::make('policy_data.claim_notes')
                        ->label(__('hrppn.resources.employment.policies.claim_notes'))
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'claim_policy'",
                'x-cloak' => true,
            ]);
    }

    protected function buildTimeoffPolicySection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    Select::make('policy_data.work_schedule_type')
                        ->label(__('hrppn.resources.employment.policies.work_schedule_type'))
                        ->options(WorkScheduleType::options())
                        ->default(WorkScheduleType::Standard->value),

                    TextInput::make('policy_data.break_minutes')
                        ->label(__('hrppn.resources.employment.policies.break_minutes'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(240)
                        ->default(60),

                    TextInput::make('policy_data.work_start_time')
                        ->label(__('hrppn.resources.employment.policies.work_start_time'))
                        ->type('time')
                        ->default('08:00'),

                    TextInput::make('policy_data.work_end_time')
                        ->label(__('hrppn.resources.employment.policies.work_end_time'))
                        ->type('time')
                        ->default('17:00'),

                    TextInput::make('policy_data.grace_late_minutes')
                        ->label(__('hrppn.resources.employment.policies.grace_late_minutes'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(120)
                        ->default(15),

                    Toggle::make('policy_data.overtime_eligible')
                        ->label(__('hrppn.resources.employment.policies.overtime_eligible'))
                        ->default(true),

                    Toggle::make('policy_data.timeoff_in_lieu_eligible')
                        ->label(__('hrppn.resources.employment.policies.timeoff_in_lieu_eligible'))
                        ->default(false),

                    Toggle::make('policy_data.geofence_required')
                        ->label(__('hrppn.resources.employment.policies.geofence_required'))
                        ->default(true),

                    Textarea::make('policy_data.timeoff_notes')
                        ->label(__('hrppn.resources.employment.policies.timeoff_notes'))
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'timeoff_policy'",
                'x-cloak' => true,
            ]);
    }

    /**
     * @return array{
     *     has_user: bool,
     *     is_active: bool,
     *     is_admin: bool,
     *     role_value: ?string,
     *     badge_label: string,
     *     color: string,
     * }
     */
    public function resolveStaffAccountStatus(?Employment $record): array
    {
        $user = $record?->employee->user;

        if (! $record instanceof Employment || ! $user instanceof User) {
            return [
                'has_user' => false,
                'is_active' => false,
                'is_admin' => false,
                'role_value' => null,
                'badge_label' => __('hrppn.resources.employment.login_account.role_badge_unlinked'),
                'color' => 'gray',
            ];
        }

        if ($user->isSuperAdmin()) {
            $role = SystemRole::SuperAdmin;
        } else {
            app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);
            $user->unsetRelation('roles');
            $roleName = $user->getRoleNames()->first();
            $role = is_string($roleName) ? (SystemRole::tryFrom($roleName) ?? SystemRole::Staff) : SystemRole::Staff;
        }

        $badgeLabel = match ($role) {
            SystemRole::SuperAdmin => __('hrppn.resources.employment.login_account.role_badge_super_admin'),
            SystemRole::HrPpn, SystemRole::BranchAdmin => __('hrppn.resources.employment.login_account.role_badge_branch_admin', [
                'role' => $role->getLabel(),
            ]),
            SystemRole::Staff => __('hrppn.resources.employment.login_account.role_badge_staff'),
        };

        $color = match ($role) {
            SystemRole::SuperAdmin => 'danger',
            SystemRole::HrPpn, SystemRole::BranchAdmin => 'primary',
            SystemRole::Staff => 'gray',
        };

        return [
            'has_user' => true,
            'is_active' => (bool) $user->is_active,
            'is_admin' => $role !== SystemRole::Staff,
            'role_value' => $role->value,
            'badge_label' => $badgeLabel,
            'color' => $color,
        ];
    }

    protected function buildAppSettingSection(): Group
    {
        return Group::make([
            Section::make(__('hrppn.resources.employment.sections.login_account'))
                ->description(__('hrppn.resources.employment.sections.login_account_desc'))
                ->icon('heroicon-o-key')
                ->iconColor('success')
                ->compact()
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TextEntry::make('login_status_display')
                        ->label(__('hrppn.resources.employment.login_account.status_label'))
                        ->badge()
                        ->state(function (?Employment $record): string {
                            $user = $record?->employee->user;
                            if (! $user instanceof User) {
                                return __('hrppn.resources.employment.login_account.status_unlinked');
                            }

                            return $user->is_active
                                ? __('hrppn.resources.employment.login_account.status_linked')
                                : __('hrppn.resources.employment.login_account.status_disabled');
                        })
                        ->color(function (?Employment $record): string {
                            $user = $record?->employee->user;
                            if (! $user instanceof User) {
                                return 'warning';
                            }

                            return $user->is_active ? 'success' : 'danger';
                        }),

                    TextEntry::make('login_role_display')
                        ->label(__('hrppn.resources.employment.login_account.role_label'))
                        ->badge()
                        ->color(fn (?Employment $record): string => $this->resolveStaffAccountStatus($record)['color'])
                        ->state(fn (?Employment $record): string => $this->resolveStaffAccountStatus($record)['badge_label']),

                    TextEntry::make('login_email_display')
                        ->label(__('hrppn.resources.employment.login_account.login_email_label'))
                        ->state(function (?Employment $record): string {
                            $user = $record?->employee->user;

                            return $user instanceof User ? $user->email : ($record?->employee->personal_email ?: '-');
                        })
                        ->copyable(fn (?Employment $record): bool => $record?->employee->user instanceof User || filled($record?->employee->personal_email)),

                    TextEntry::make('login_ic_display')
                        ->label(__('hrppn.resources.employment.login_account.login_ic_label'))
                        ->state(function (?Employment $record): string {
                            if (! $record instanceof Employment) {
                                return '-';
                            }

                            return filled($record->employee->ic_no)
                                ? MalaysianIcParser::normalize($record->employee->ic_no)
                                : '-';
                        })
                        ->helperText(__('hrppn.resources.employment.login_account.login_ic_helper'))
                        ->copyable(fn (?Employment $record): bool => filled($record?->employee->ic_no)),

                    TextEntry::make('login_2fa_display')
                        ->label(__('hrppn.resources.user.fields.two_factor_status'))
                        ->badge()
                        ->visible(fn (): bool => Filament::hasMultiFactorAuthentication())
                        ->state(function (?Employment $record): string {
                            $user = $record?->employee->user;
                            if (! $user instanceof User) {
                                return '-';
                            }

                            return filled($user->app_authentication_secret)
                                ? __('hrppn.resources.user.fields.two_factor_enabled')
                                : __('hrppn.resources.user.fields.two_factor_disabled');
                        })
                        ->color(function (?Employment $record): string {
                            $user = $record?->employee->user;
                            if (! $user instanceof User) {
                                return 'gray';
                            }

                            return filled($user->app_authentication_secret) ? 'success' : 'warning';
                        }),
                ]),

            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    Select::make('app_setting_data.user_locale')
                        ->label(__('hrppn.resources.employment.policies.user_locale'))
                        ->options([
                            'ms' => 'Bahasa Melayu (BM)',
                            'en' => 'English (EN)',
                        ])
                        ->visible(fn (?Employment $record): bool => $record?->employee->user instanceof User),

                    Toggle::make('app_setting_data.user_is_active')
                        ->label(__('hrppn.resources.employment.policies.user_is_active'))
                        ->visible(fn (?Employment $record): bool => $record?->employee->user instanceof User),

                    Toggle::make('policy_data.allow_mobile_checkin')
                        ->label(__('hrppn.resources.employment.policies.allow_mobile_checkin'))
                        ->default(true),

                    Toggle::make('policy_data.allow_ess_profile_update')
                        ->label(__('hrppn.resources.employment.policies.allow_ess_profile_update'))
                        ->default(true),

                    Toggle::make('policy_data.notify_payslip_email')
                        ->label(__('hrppn.resources.employment.policies.notify_payslip_email'))
                        ->default(true),

                    Toggle::make('policy_data.notify_leave_email')
                        ->label(__('hrppn.resources.employment.policies.notify_leave_email'))
                        ->default(true),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'app_setting'",
                'x-cloak' => true,
            ]);
    }

    /**
     * @return Collection<int, LeavePolicy>
     */
    public function getApplicableLeavePolicies(): Collection
    {
        /** @var Employment|null $record */
        $record = $this->record;
        if (! $record instanceof Employment) {
            return collect();
        }

        return LeavePolicy::query()
            ->withoutGlobalScope('branch')
            ->with('leaveType')
            ->where('branch_id', $record->branch_id)
            ->where('is_active', true)
            ->where(function (Builder $query) use ($record): void {
                $query->whereNull('employment_type_id')
                    ->orWhere('employment_type_id', $record->employment_type_id);
            })
            ->orderBy('leave_type_id')
            ->orderBy('min_service_years')
            ->get();
    }

    /**
     * @return Collection<int, LeaveEntitlement>
     */
    public function getCurrentYearLeaveEntitlements(): Collection
    {
        /** @var Employment|null $record */
        $record = $this->record;
        if (! $record instanceof Employment) {
            return collect();
        }

        return LeaveEntitlement::query()
            ->withoutGlobalScope('branch')
            ->with('leaveType')
            ->where('employment_id', $record->getKey())
            ->where('year', (int) now()->year)
            ->orderBy('leave_type_id')
            ->get();
    }

    /**
     * @return Collection<int, ClaimType>
     */
    public function getActiveClaimTypes(): Collection
    {
        /** @var Employment|null $record */
        $record = $this->record;
        if (! $record instanceof Employment) {
            return collect();
        }

        return ClaimType::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $record->branch_id)
            ->where('is_active', true)
            ->orderBy('name_ms')
            ->get();
    }

    protected function resolveSectionForField(string $fieldKey): string
    {
        return match (true) {
            str_starts_with($fieldKey, 'data.employee_data.phone'),
            str_starts_with($fieldKey, 'data.employee_data.personal_email'),
            str_starts_with($fieldKey, 'data.employee_data.permanent_address'),
            str_starts_with($fieldKey, 'data.employee_data.correspondence_address') => 'contact',
            str_starts_with($fieldKey, 'data.employee_data.bank_'),
            str_starts_with($fieldKey, 'data.employee_data.epf_'),
            str_starts_with($fieldKey, 'data.employee_data.socso_'),
            str_starts_with($fieldKey, 'data.employee_data.income_tax_'),
            str_starts_with($fieldKey, 'data.employee_data.pcb_'),
            str_starts_with($fieldKey, 'data.employee_data.has_zakat'),
            str_starts_with($fieldKey, 'data.employee_data.zakat_'),
            str_starts_with($fieldKey, 'data.current_basic_salary') => 'compensation',
            str_starts_with($fieldKey, 'data.employee_data.') => 'personal',
            str_starts_with($fieldKey, 'data.policy_data.annual_leave_'),
            str_starts_with($fieldKey, 'data.policy_data.carry_forward_'),
            str_starts_with($fieldKey, 'data.policy_data.leave_') => 'leave_policy',
            str_starts_with($fieldKey, 'data.policy_data.claim_'),
            str_starts_with($fieldKey, 'data.policy_data.mileage_'),
            str_starts_with($fieldKey, 'data.policy_data.monthly_claim_'),
            str_starts_with($fieldKey, 'data.policy_data.annual_claim_') => 'claim_policy',
            str_starts_with($fieldKey, 'data.policy_data.work_'),
            str_starts_with($fieldKey, 'data.policy_data.break_'),
            str_starts_with($fieldKey, 'data.policy_data.grace_'),
            str_starts_with($fieldKey, 'data.policy_data.overtime_'),
            str_starts_with($fieldKey, 'data.policy_data.timeoff_'),
            str_starts_with($fieldKey, 'data.policy_data.geofence_') => 'timeoff_policy',
            str_starts_with($fieldKey, 'data.policy_data.allow_'),
            str_starts_with($fieldKey, 'data.policy_data.notify_'),
            str_starts_with($fieldKey, 'data.app_setting_data.') => 'app_setting',
            default => 'employment',
        };
    }
}
