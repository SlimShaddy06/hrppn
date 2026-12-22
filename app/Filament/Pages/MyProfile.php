<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\BloodType;
use App\Enums\DocumentCategory;
use App\Enums\EducationLevel;
use App\Enums\Gender;
use App\Enums\IcColor;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\ProfileUpdateStatus;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use App\Support\EmployeePhotoOptimizer;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;

/**
 * @property Schema $form
 */
class MyProfile extends Page
{
    protected string $view = 'filament.pages.my-profile';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 1;

    #[Url(as: 'section')]
    public string $activeSection = 'personal';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('hrppn.my_profile.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.my_profile.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.hr');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function setActiveSection(string $section): void
    {
        if (array_key_exists($section, $this->getProfileSections())) {
            $this->activeSection = $section;
        }
    }

    /**
     * @return array<string, array{label: string, heading: string, description: string, icon: string}>
     */
    public function getProfileSections(): array
    {
        return [
            'personal' => [
                'label' => __('hrppn.resources.employment.tabs.personal'),
                'heading' => __('hrppn.resources.employment.sections.personal'),
                'description' => __('hrppn.resources.employment.sections.personal_desc'),
                'icon' => 'heroicon-o-user-circle',
            ],
            'contact' => [
                'label' => __('hrppn.my_profile.tabs.contact'),
                'heading' => __('hrppn.my_profile.section_contact'),
                'description' => __('hrppn.my_profile.section_contact_desc'),
                'icon' => 'heroicon-o-phone',
            ],
            'bank_statutory' => [
                'label' => __('hrppn.my_profile.tabs.bank_statutory'),
                'heading' => __('hrppn.my_profile.section_bank_statutory'),
                'description' => __('hrppn.my_profile.section_bank_statutory_desc'),
                'icon' => 'heroicon-o-building-library',
            ],
            'family' => [
                'label' => __('hrppn.my_profile.tabs.family'),
                'heading' => __('hrppn.resources.employment.sections.family_detail'),
                'description' => __('hrppn.resources.employment.sections.family_detail_desc'),
                'icon' => 'heroicon-o-users',
            ],
            'qualifications' => [
                'label' => __('hrppn.my_profile.tabs.qualifications'),
                'heading' => __('hrppn.my_profile.section_qualifications'),
                'description' => __('hrppn.my_profile.section_qualifications_desc'),
                'icon' => 'heroicon-o-academic-cap',
            ],
            'training_documents' => [
                'label' => __('hrppn.my_profile.tabs.training_documents'),
                'heading' => __('hrppn.my_profile.section_training_documents'),
                'description' => __('hrppn.my_profile.section_training_documents_desc'),
                'icon' => 'heroicon-o-folder-open',
            ],
        ];
    }

    public function mount(): void
    {
        $employment = $this->resolveActiveEmployment();
        if ($employment === null) {
            return;
        }

        if (! array_key_exists($this->activeSection, $this->getProfileSections())) {
            $this->activeSection = 'personal';
        }

        $this->fillFormFromEmployment($employment);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->gap(false)
            ->components([
                $this->buildPersonalSection()->columnSpanFull()->gap(),
                $this->buildContactSection()->columnSpanFull()->gap(),
                $this->buildBankStatutorySection()->columnSpanFull()->gap(),
                $this->buildFamilySection()->columnSpanFull()->gap(),
                $this->buildQualificationsSection()->columnSpanFull()->gap(),
                $this->buildTrainingDocumentsSection()->columnSpanFull()->gap(),

                Section::make(__('hrppn.resources.profile_update_request.fields.reason'))
                    ->description(__('hrppn.my_profile.section_reason_desc'))
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
                    ->iconColor('gray')
                    ->compact()
                    ->extraAttributes(['class' => 'mt-6'])
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('hrppn.resources.profile_update_request.fields.reason'))
                            ->rows(2),
                    ]),
            ])
            ->statePath('data');
    }

    public function submitRequest(): void
    {
        $employment = $this->resolveActiveEmployment();
        /** @var User|null $user */
        $user = Auth::user();

        if ($employment === null || $user === null) {
            return;
        }

        $state = $this->form->getState();

        try {
            $input = [
                'photo_path' => $state['photo_path'] ?? null,
                'first_name' => $state['first_name'] ?? null,
                'last_name' => $state['last_name'] ?? null,
                'full_name' => $state['full_name'] ?? null,
                'ic_no' => $state['ic_no'] ?? null,
                'old_ic_no' => $state['old_ic_no'] ?? null,
                'ic_color' => $state['ic_color'] ?? null,
                'passport_no' => $state['passport_no'] ?? null,
                'date_of_birth' => $state['date_of_birth'] ?? null,
                'place_of_birth' => $state['place_of_birth'] ?? null,
                'gender' => $state['gender'] ?? null,
                'race' => $state['race'] ?? null,
                'religion' => $state['religion'] ?? null,
                'blood_type' => $state['blood_type'] ?? null,
                'education_level' => $state['education_level'] ?? null,
                'marital_status' => $state['marital_status'] ?? null,
                'family_members_count' => $state['family_members_count'] ?? null,
                'nationality' => $state['nationality'] ?? null,
                'phone' => $state['phone'] ?? null,
                'personal_email' => $state['personal_email'] ?? null,
                'permanent_address' => $state['permanent_address'] ?? null,
                'correspondence_address' => $state['correspondence_address'] ?? null,
                'bank_name' => $state['bank_name'] ?? null,
                'bank_account_no' => $state['bank_account_no'] ?? null,
                'epf_no' => $state['epf_no'] ?? null,
                'socso_no' => $state['socso_no'] ?? null,
                'income_tax_no' => $state['income_tax_no'] ?? null,
                'pcb_category' => $state['pcb_category'] ?? null,
                'has_zakat' => (bool) ($state['has_zakat'] ?? false),
                'zakat_amount_rm' => $state['zakat_amount_rm'] ?? '0.00',
                'epf_employee_rate' => $state['epf_employee_rate'] ?? null,
                'spouses' => array_values((array) ($state['spouses'] ?? [])),
                'children' => array_values((array) ($state['children'] ?? [])),
                'emergency_contacts' => array_values((array) ($state['emergency_contacts'] ?? [])),
                'educations' => array_values((array) ($state['educations'] ?? [])),
                'experiences' => array_values((array) ($state['experiences'] ?? [])),
                'trainings' => array_values((array) ($state['trainings'] ?? [])),
                'documents' => array_values((array) ($state['documents'] ?? [])),
            ];

            app(ProfileUpdateRequestService::class)->submit(
                employment: $employment,
                actor: $user,
                input: $input,
                reason: isset($state['reason']) && is_string($state['reason']) ? $state['reason'] : null,
            );

            $this->fillFormFromEmployment($employment);

            Notification::make()
                ->title(__('hrppn.my_profile.submitted_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->warning()
                ->send();
        }
    }

    public function cancelRequest(int $requestId): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var ProfileUpdateRequest|null $request */
        $request = ProfileUpdateRequest::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->where('status', ProfileUpdateStatus::Pending->value)
            ->find($requestId);

        if ($request === null) {
            return;
        }

        app(ProfileUpdateRequestService::class)->cancel($request, $user);

        Notification::make()
            ->title(__('hrppn.my_profile.cancelled_notice'))
            ->success()
            ->send();
    }

    protected function onValidationError(ValidationException $exception): void
    {
        $firstField = array_key_first($exception->errors());
        if (is_string($firstField)) {
            $this->activeSection = $this->resolveSectionForField($firstField);
        }

        parent::onValidationError($exception);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employment = $this->resolveActiveEmployment();
        /** @var User|null $user */
        $user = Auth::user();

        $requests = $user !== null
            ? ProfileUpdateRequest::query()
                ->withoutGlobalScope('branch')
                ->with('reviewer')
                ->where('user_id', $user->getKey())
                ->latest('id')
                ->limit(15)
                ->get()
            : collect();

        return [
            'employment' => $employment,
            'employee' => $employment?->employee,
            'requests' => $requests,
        ];
    }

    protected function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with([
                'branch',
                'department',
                'position',
                'grade',
                'employmentType',
                'employee.spouses',
                'employee.children',
                'employee.emergencyContacts',
                'employee.educations',
                'employee.experiences',
                'employee.documents',
                'trainings',
            ])
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }

    private function fillFormFromEmployment(Employment $employment): void
    {
        $employee = $employment->employee;
        $employee->ensurePhotoExistsOnDisk();

        $relations = app(ProfileUpdateRequestService::class)->snapshotRelations($employment);
        $trainings = array_map(function (array $item): array {
            $costSen = isset($item['cost_sen']) && is_numeric($item['cost_sen']) ? (int) $item['cost_sen'] : 0;
            unset($item['cost_sen']);
            $item['cost_rm'] = MoneyHelper::toRinggitString($costSen);

            return $item;
        }, $relations['trainings']);

        $this->form->fill([
            'photo_path' => $employee->photo_path,
            'first_name' => $employee->first_name,
            'last_name' => $employee->last_name,
            'full_name' => $employee->full_name,
            'ic_no' => $employee->ic_no,
            'old_ic_no' => $employee->old_ic_no,
            'ic_color' => $employee->ic_color?->value,
            'passport_no' => $employee->passport_no,
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'place_of_birth' => $employee->place_of_birth,
            'gender' => $employee->gender?->value,
            'race' => $employee->race,
            'religion' => $employee->religion,
            'blood_type' => $employee->blood_type?->value,
            'education_level' => $employee->education_level?->value,
            'marital_status' => $employee->marital_status?->value,
            'family_members_count' => $employee->family_members_count,
            'nationality' => $employee->nationality,
            'phone' => $employee->phone,
            'personal_email' => $employee->personal_email,
            'permanent_address' => $employee->permanent_address,
            'correspondence_address' => $employee->correspondence_address,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $employee->bank_account_no,
            'epf_no' => $employee->epf_no,
            'socso_no' => $employee->socso_no,
            'income_tax_no' => $employee->income_tax_no,
            'pcb_category' => $employee->pcb_category?->value,
            'has_zakat' => (bool) $employee->has_zakat,
            'zakat_amount_rm' => MoneyHelper::toRinggitString((int) $employee->zakat_amount_sen),
            'epf_employee_rate' => $employee->epf_employee_rate,
            'spouses' => $relations['spouses'],
            'children' => $relations['children'],
            'emergency_contacts' => $relations['emergency_contacts'],
            'educations' => $relations['educations'],
            'experiences' => $relations['experiences'],
            'trainings' => $trainings,
            'documents' => $relations['documents'],
            'reason' => null,
        ]);
    }

    protected function buildPersonalSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    FileUpload::make('photo_path')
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

                    TextInput::make('first_name')
                        ->label(__('hrppn.resources.employment.fields.first_name'))
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $combined = trim(((string) $state).' '.((string) $get('last_name')));
                            if ($combined !== '') {
                                $set('full_name', $combined);
                            }
                        }),

                    TextInput::make('last_name')
                        ->label(__('hrppn.resources.employment.fields.last_name'))
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $combined = trim(((string) $get('first_name')).' '.((string) $state));
                            if ($combined !== '') {
                                $set('full_name', $combined);
                            }
                        }),

                    TextInput::make('full_name')
                        ->label(__('hrppn.resources.employment.fields.full_name'))
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),

                    TextInput::make('ic_no')
                        ->label(__('hrppn.resources.employment.fields.ic_no'))
                        ->placeholder('900512-11-5123')
                        ->maxLength(30)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            if ($state === null || $state === '') {
                                return;
                            }

                            $dob = MalaysianIcParser::extractDateOfBirth($state);
                            if ($dob !== null) {
                                $set('date_of_birth', $dob->toDateString());
                            }

                            $gender = MalaysianIcParser::extractGender($state);
                            if ($gender !== null) {
                                $set('gender', $gender->value);
                            }
                        }),

                    DatePicker::make('date_of_birth')
                        ->label(__('hrppn.resources.employment.fields.date_of_birth'))
                        ->displayFormat('d/m/Y'),

                    TextInput::make('old_ic_no')
                        ->label(__('hrppn.resources.employment.fields.old_ic_no'))
                        ->maxLength(40),

                    Select::make('ic_color')
                        ->label(__('hrppn.resources.employment.fields.ic_color'))
                        ->options(IcColor::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('place_of_birth')
                        ->label(__('hrppn.resources.employment.fields.place_of_birth'))
                        ->maxLength(120),

                    Select::make('gender')
                        ->label(__('hrppn.resources.employment.fields.gender'))
                        ->options(Gender::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('race')
                        ->label(__('hrppn.resources.employment.fields.race'))
                        ->options(fn (): array => Employee::raceOptions($this->resolveActiveEmployment()?->employee?->race))
                        ->searchable()
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('religion')
                        ->label(__('hrppn.resources.employment.fields.religion'))
                        ->options(fn (): array => Employee::religionOptions($this->resolveActiveEmployment()?->employee?->religion))
                        ->searchable()
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('blood_type')
                        ->label(__('hrppn.resources.employment.fields.blood_type'))
                        ->options(BloodType::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('education_level')
                        ->label(__('hrppn.resources.employment.fields.education_level'))
                        ->options(EducationLevel::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    Select::make('marital_status')
                        ->label(__('hrppn.resources.employment.fields.marital_status'))
                        ->options(MaritalStatus::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('family_members_count')
                        ->label(__('hrppn.resources.employment.fields.family_members_count'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(99),

                    TextInput::make('nationality')
                        ->label(__('hrppn.resources.employment.fields.nationality'))
                        ->default('Malaysia')
                        ->maxLength(60),

                    TextInput::make('passport_no')
                        ->label(__('hrppn.resources.employment.fields.passport_no'))
                        ->maxLength(60),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'personal'",
                'x-cloak' => true,
            ]);
    }

    protected function buildContactSection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('phone')
                        ->label(__('hrppn.resources.profile_update_request.fields.phone'))
                        ->tel()
                        ->maxLength(50),

                    TextInput::make('personal_email')
                        ->label(__('hrppn.resources.profile_update_request.fields.personal_email'))
                        ->email()
                        ->maxLength(255),

                    Textarea::make('permanent_address')
                        ->label(__('hrppn.resources.profile_update_request.fields.permanent_address'))
                        ->rows(3),

                    Textarea::make('correspondence_address')
                        ->label(__('hrppn.resources.profile_update_request.fields.correspondence_address'))
                        ->rows(3),
                ]),

            Section::make(__('hrppn.relations.emergency_contacts.title'))
                ->icon('heroicon-o-phone-arrow-up-right')
                ->compact()
                ->extraAttributes(['class' => 'mt-4'])
                ->schema([
                    Repeater::make('emergency_contacts')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_emergency_contact'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['name']) && is_string($state['name']) && $state['name'] !== ''
                            ? $state['name'].(isset($state['relationship']) && $state['relationship'] !== '' ? " ({$state['relationship']})" : '')
                            : null)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('name')
                                ->label(__('hrppn.relations.emergency_contacts.name'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('relationship')
                                ->label(__('hrppn.relations.emergency_contacts.relationship'))
                                ->required()
                                ->maxLength(60),
                            TextInput::make('phone')
                                ->label(__('hrppn.relations.emergency_contacts.phone'))
                                ->tel()
                                ->required()
                                ->maxLength(50),
                            Toggle::make('is_primary')
                                ->label(__('hrppn.relations.emergency_contacts.is_primary'))
                                ->default(false),
                            Textarea::make('address')
                                ->label(__('hrppn.relations.emergency_contacts.address'))
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'contact'",
                'x-cloak' => true,
            ]);
    }

    protected function buildBankStatutorySection(): Group
    {
        return Group::make([
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('bank_name')
                        ->label(__('hrppn.resources.profile_update_request.fields.bank_name'))
                        ->maxLength(100),

                    TextInput::make('bank_account_no')
                        ->label(__('hrppn.resources.profile_update_request.fields.bank_account_no'))
                        ->maxLength(60),

                    TextInput::make('epf_no')
                        ->label(__('hrppn.resources.employment.fields.epf_no'))
                        ->maxLength(50),

                    TextInput::make('socso_no')
                        ->label(__('hrppn.resources.employment.fields.socso_no'))
                        ->maxLength(50),

                    TextInput::make('income_tax_no')
                        ->label(__('hrppn.resources.employment.fields.income_tax_no'))
                        ->maxLength(60),

                    Select::make('pcb_category')
                        ->label(__('hrppn.resources.employment.fields.pcb_category'))
                        ->options(PcbCategory::options())
                        ->placeholder(__('hrppn.resources.employment.helpers.select_option')),

                    TextInput::make('epf_employee_rate')
                        ->label(__('hrppn.resources.employment.fields.epf_employee_rate'))
                        ->numeric()
                        ->suffix('%')
                        ->minValue(0)
                        ->maxValue(100),

                    Toggle::make('has_zakat')
                        ->label(__('hrppn.resources.employment.fields.has_zakat'))
                        ->default(false),

                    TextInput::make('zakat_amount_rm')
                        ->label(__('hrppn.resources.employment.fields.zakat_amount_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->minValue(0)
                        ->default('0.00'),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'bank_statutory'",
                'x-cloak' => true,
            ]);
    }

    protected function buildFamilySection(): Group
    {
        return Group::make([
            Section::make(__('hrppn.relations.spouses.title'))
                ->icon('heroicon-o-heart')
                ->compact()
                ->schema([
                    Repeater::make('spouses')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_spouse'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['name']) && is_string($state['name']) && $state['name'] !== '' ? $state['name'] : null)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('name')
                                ->label(__('hrppn.relations.spouses.name'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('ic_no')
                                ->label(__('hrppn.relations.spouses.ic_no'))
                                ->maxLength(30),
                            Toggle::make('is_working')
                                ->label(__('hrppn.relations.spouses.is_working'))
                                ->default(false),
                            TextInput::make('employer_name')
                                ->label(__('hrppn.relations.spouses.employer_name'))
                                ->maxLength(255),
                            TextInput::make('phone')
                                ->label(__('hrppn.relations.spouses.phone'))
                                ->maxLength(50),
                        ]),
                ]),

            Section::make(__('hrppn.relations.children.title'))
                ->icon('heroicon-o-users')
                ->compact()
                ->extraAttributes(['class' => 'mt-4'])
                ->schema([
                    Repeater::make('children')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_child'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['name']) && is_string($state['name']) && $state['name'] !== '' ? $state['name'] : null)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('name')
                                ->label(__('hrppn.relations.children.name'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('ic_or_birth_cert_no')
                                ->label(__('hrppn.relations.children.ic_or_birth_cert_no'))
                                ->maxLength(40),
                            DatePicker::make('date_of_birth')
                                ->label(__('hrppn.relations.children.date_of_birth'))
                                ->displayFormat('d/m/Y'),
                            Toggle::make('is_studying_tertiary')
                                ->label(__('hrppn.relations.children.is_studying_tertiary'))
                                ->default(false),
                            Toggle::make('is_disabled')
                                ->label(__('hrppn.relations.children.is_disabled'))
                                ->default(false),
                        ]),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'family'",
                'x-cloak' => true,
            ]);
    }

    protected function buildQualificationsSection(): Group
    {
        return Group::make([
            Section::make(__('hrppn.relations.educations.title'))
                ->icon('heroicon-o-academic-cap')
                ->compact()
                ->schema([
                    Repeater::make('educations')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_education'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['institution']) && is_string($state['institution']) && $state['institution'] !== ''
                            ? trim(((string) ($state['level'] ?? '')).' — '.$state['institution'])
                            : null)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('level')
                                ->label(__('hrppn.relations.educations.level'))
                                ->required()
                                ->maxLength(60),
                            TextInput::make('institution')
                                ->label(__('hrppn.relations.educations.institution'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('field_of_study')
                                ->label(__('hrppn.relations.educations.field_of_study'))
                                ->maxLength(255),
                            TextInput::make('year_completed')
                                ->label(__('hrppn.relations.educations.year_completed'))
                                ->numeric()
                                ->minValue(1950)
                                ->maxValue(2100),
                            TextInput::make('grade_or_cgpa')
                                ->label(__('hrppn.relations.educations.grade_or_cgpa'))
                                ->maxLength(40),
                            TextInput::make('certificate_name')
                                ->label(__('hrppn.relations.educations.certificate_name'))
                                ->maxLength(255),
                        ]),
                ]),

            Section::make(__('hrppn.relations.experiences.title'))
                ->icon('heroicon-o-briefcase')
                ->compact()
                ->extraAttributes(['class' => 'mt-4'])
                ->schema([
                    Repeater::make('experiences')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_experience'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['employer_name']) && is_string($state['employer_name']) && $state['employer_name'] !== ''
                            ? trim($state['employer_name'].' — '.((string) ($state['position_title'] ?? '')))
                            : null)
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('employer_name')
                                ->label(__('hrppn.relations.experiences.employer_name'))
                                ->required()
                                ->maxLength(255),
                            TextInput::make('position_title')
                                ->label(__('hrppn.relations.experiences.position_title'))
                                ->required()
                                ->maxLength(255),
                            DatePicker::make('start_date')
                                ->label(__('hrppn.relations.experiences.start_date'))
                                ->displayFormat('d/m/Y'),
                            DatePicker::make('end_date')
                                ->label(__('hrppn.relations.experiences.end_date'))
                                ->displayFormat('d/m/Y'),
                            Textarea::make('responsibilities')
                                ->label(__('hrppn.relations.experiences.responsibilities'))
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'qualifications'",
                'x-cloak' => true,
            ]);
    }

    protected function buildTrainingDocumentsSection(): Group
    {
        return Group::make([
            Section::make(__('hrppn.relations.trainings.title'))
                ->icon('heroicon-o-bookmark-square')
                ->compact()
                ->schema([
                    Repeater::make('trainings')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_training'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['title']) && is_string($state['title']) && $state['title'] !== '' ? $state['title'] : null)
                        ->schema([
                            Hidden::make('id'),
                            Hidden::make('original_filename'),
                            TextInput::make('title')
                                ->label(__('hrppn.relations.trainings.course_title'))
                                ->required()
                                ->maxLength(255)
                                ->columnSpanFull(),
                            TextInput::make('provider')
                                ->label(__('hrppn.relations.trainings.provider'))
                                ->maxLength(255),
                            TextInput::make('certificate_no')
                                ->label(__('hrppn.relations.trainings.certificate_no'))
                                ->maxLength(80),
                            Select::make('training_type')
                                ->label(__('hrppn.relations.trainings.training_type'))
                                ->options(TrainingType::options())
                                ->default(TrainingType::External->value)
                                ->required(),
                            Select::make('status')
                                ->label(__('hrppn.relations.trainings.status'))
                                ->options(TrainingStatus::options())
                                ->default(TrainingStatus::Completed->value)
                                ->required(),
                            DatePicker::make('start_date')
                                ->label(__('hrppn.relations.trainings.start_date'))
                                ->displayFormat('d/m/Y'),
                            DatePicker::make('end_date')
                                ->label(__('hrppn.relations.trainings.end_date'))
                                ->displayFormat('d/m/Y'),
                            TextInput::make('duration_hours')
                                ->label(__('hrppn.relations.trainings.duration_hours'))
                                ->numeric()
                                ->minValue(0)
                                ->step(0.5),
                            TextInput::make('cost_rm')
                                ->label(__('hrppn.relations.trainings.cost_rm'))
                                ->numeric()
                                ->minValue(0)
                                ->default('0.00')
                                ->prefix('RM'),
                            DatePicker::make('expires_at')
                                ->label(__('hrppn.relations.trainings.expires_at'))
                                ->displayFormat('d/m/Y'),
                            FileUpload::make('certificate_path')
                                ->label(__('hrppn.relations.trainings.certificate_file'))
                                ->disk('private')
                                ->directory('employee-trainings')
                                ->storeFileNamesIn('original_filename')
                                ->columnSpanFull(),
                            Textarea::make('notes')
                                ->label(__('hrppn.relations.trainings.notes'))
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                ]),

            Section::make(__('hrppn.relations.documents.title'))
                ->icon('heroicon-o-folder-open')
                ->compact()
                ->extraAttributes(['class' => 'mt-4'])
                ->schema([
                    Repeater::make('documents')
                        ->hiddenLabel()
                        ->addActionLabel(__('hrppn.my_profile.add_document'))
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->itemLabel(fn (array $state): ?string => isset($state['title']) && is_string($state['title']) && $state['title'] !== '' ? $state['title'] : null)
                        ->schema([
                            Hidden::make('id'),
                            Hidden::make('original_filename'),
                            Select::make('category')
                                ->label(__('hrppn.relations.documents.category'))
                                ->options(DocumentCategory::options())
                                ->default(DocumentCategory::Other->value)
                                ->required(),
                            TextInput::make('title')
                                ->label(__('hrppn.relations.documents.title_field'))
                                ->required()
                                ->maxLength(255),
                            DatePicker::make('expires_at')
                                ->label(__('hrppn.relations.documents.expires_at'))
                                ->displayFormat('d/m/Y'),
                            FileUpload::make('file_path')
                                ->label(__('hrppn.relations.documents.file'))
                                ->disk('private')
                                ->directory('employee-documents')
                                ->storeFileNamesIn('original_filename')
                                ->required()
                                ->columnSpanFull(),
                            Textarea::make('notes')
                                ->label(__('hrppn.common.notes'))
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                ]),
        ])
            ->extraAttributes([
                'x-show' => "activeSection === 'training_documents'",
                'x-cloak' => true,
            ]);
    }

    private function resolveSectionForField(string $fieldKey): string
    {
        return match (true) {
            str_starts_with($fieldKey, 'data.phone'),
            str_starts_with($fieldKey, 'data.personal_email'),
            str_starts_with($fieldKey, 'data.permanent_address'),
            str_starts_with($fieldKey, 'data.correspondence_address'),
            str_starts_with($fieldKey, 'data.emergency_contacts') => 'contact',
            str_starts_with($fieldKey, 'data.bank_'),
            str_starts_with($fieldKey, 'data.epf_'),
            str_starts_with($fieldKey, 'data.socso_'),
            str_starts_with($fieldKey, 'data.income_tax_'),
            str_starts_with($fieldKey, 'data.pcb_'),
            str_starts_with($fieldKey, 'data.has_zakat'),
            str_starts_with($fieldKey, 'data.zakat_') => 'bank_statutory',
            str_starts_with($fieldKey, 'data.spouses'),
            str_starts_with($fieldKey, 'data.children') => 'family',
            str_starts_with($fieldKey, 'data.educations'),
            str_starts_with($fieldKey, 'data.experiences') => 'qualifications',
            str_starts_with($fieldKey, 'data.trainings'),
            str_starts_with($fieldKey, 'data.documents') => 'training_documents',
            default => 'personal',
        };
    }
}
