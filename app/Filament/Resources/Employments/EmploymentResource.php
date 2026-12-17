<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments;

use App\Enums\BloodType;
use App\Enums\BranchType;
use App\Enums\EducationLevel;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\IcColor;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\SystemRole;
use App\Filament\Resources\Employments\Pages\CreateEmployment;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Filament\Resources\Employments\Pages\ViewEmployment;
use App\Filament\Resources\Employments\RelationManagers\AllowancesRelationManager;
use App\Filament\Resources\Employments\RelationManagers\ChildrenRelationManager;
use App\Filament\Resources\Employments\RelationManagers\DeductionsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\DisciplinaryRecordsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\EducationsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\EmergencyContactsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\EquipmentsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\ExperiencesRelationManager;
use App\Filament\Resources\Employments\RelationManagers\SalaryHistoriesRelationManager;
use App\Filament\Resources\Employments\RelationManagers\ServiceEventsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\SpousesRelationManager;
use App\Filament\Resources\Employments\RelationManagers\TrainingsRelationManager;
use App\Filament\Resources\Employments\Support\OrganizationQuickSelect;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\EmployeePhotoOptimizer;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\Permission\PermissionRegistrar;

class EmploymentResource extends Resource
{
    protected static ?string $model = Employment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'staff_no';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.employment.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.employment.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
    }

    public static function isHqStateWideView(?Model $tenant = null): bool
    {
        $tenant ??= Filament::getTenant();

        if (! $tenant instanceof Branch || $tenant->type !== BranchType::PPN) {
            return false;
        }

        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->isStateWideUser();
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function scopeEloquentQueryToTenant(Builder $query, ?Model $tenant): Builder
    {
        if (self::isHqStateWideView($tenant)) {
            return $query;
        }

        return parent::scopeEloquentQueryToTenant($query, $tenant);
    }

    /**
     * @return Builder<Employment>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Employment> $query */
        $query = parent::getEloquentQuery()->with(['branch', 'employee.user', 'position']);

        if (self::isHqStateWideView()) {
            $query->withoutGlobalScope('branch');
        }

        return $query;
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if ($record instanceof Employment) {
            return self::getUrl('view', [
                'record' => $record,
                'tenant' => $record->branch ?? Filament::getTenant(),
            ]);
        }

        return parent::getGlobalSearchResultUrl($record);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['staff_no', 'employee.full_name'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 12])
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'xl' => 4])
                            ->schema([
                                Section::make(__('hrppn.resources.employment.fields.photo'))
                                    ->icon('heroicon-o-identification')
                                    ->iconColor('primary')
                                    ->compact()
                                    ->schema([
                                        FileUpload::make('employee_data.photo_path')
                                            ->hiddenLabel()
                                            ->disk('public')
                                            ->directory('employee-photos')
                                            ->image()
                                            ->imageEditor()
                                            ->imageEditorAspectRatios(['1:1'])
                                            ->imagePreviewHeight('168')
                                            ->alignStart()
                                            ->maxSize(51200)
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

                                        Grid::make(2)
                                            ->hiddenOn('create')
                                            ->schema([
                                                TextEntry::make('quick_staff_no')
                                                    ->label(__('hrppn.resources.employment.fields.staff_no'))
                                                    ->badge()
                                                    ->color('primary')
                                                    ->state(fn (?Employment $record): string => $record instanceof Employment ? $record->staff_no : '-'),

                                                TextEntry::make('quick_branch')
                                                    ->label(__('hrppn.resources.employment.fields.branch'))
                                                    ->badge()
                                                    ->color('gray')
                                                    ->state(fn (?Employment $record): string => $record instanceof Employment ? $record->branch->code : '-'),

                                                TextEntry::make('quick_position')
                                                    ->label(__('hrppn.resources.employment.fields.position'))
                                                    ->columnSpanFull()
                                                    ->state(fn (?Employment $record): string => ($record instanceof Employment && $record->position !== null)
                                                        ? $record->position->localized_name
                                                        : '-'),
                                            ]),
                                    ]),

                                Section::make(__('hrppn.resources.employment.sections.login_account'))
                                    ->icon('heroicon-o-key')
                                    ->iconColor('success')
                                    ->compact()
                                    ->columns(2)
                                    ->hiddenOn('create')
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
                                            ->color('primary')
                                            ->state(function (?Employment $record): string {
                                                if (! $record instanceof Employment) {
                                                    return '-';
                                                }

                                                $user = $record->employee->user;
                                                if (! $user instanceof User) {
                                                    return '-';
                                                }

                                                app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);
                                                $user->unsetRelation('roles');
                                                $role = $user->getRoleNames()->first();

                                                return $role !== null ? (SystemRole::tryFrom($role)?->getLabel() ?? $role) : '-';
                                            }),

                                        TextEntry::make('login_email_display')
                                            ->label(__('hrppn.resources.employment.login_account.login_email_label'))
                                            ->columnSpanFull()
                                            ->state(function (?Employment $record): string {
                                                $user = $record?->employee->user;

                                                return $user instanceof User ? $user->email : '-';
                                            })
                                            ->copyable(fn (?Employment $record): bool => $record?->employee->user instanceof User),
                                    ]),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'xl' => 8])
                            ->schema([
                                Section::make(__('hrppn.resources.employment.sections.personal'))
                                    ->description(__('hrppn.resources.employment.sections.personal_desc'))
                                    ->icon('heroicon-o-user-circle')
                                    ->iconColor('primary')
                                    ->compact()
                                    ->columns(['default' => 1, 'sm' => 2])
                                    ->schema([
                                        TextInput::make('employee_data.first_name')
                                            ->label(__('hrppn.resources.employment.fields.first_name'))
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

                                        TextInput::make('employee_data.full_name')
                                            ->label(__('hrppn.resources.employment.fields.full_name'))
                                            ->required()
                                            ->maxLength(255)
                                            ->columnSpanFull(),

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

                                        TextInput::make('employee_data.phone')
                                            ->label(__('hrppn.resources.employment.fields.phone'))
                                            ->tel()
                                            ->maxLength(50),

                                        TextInput::make('employee_data.personal_email')
                                            ->label(__('hrppn.resources.employment.fields.personal_email'))
                                            ->email()
                                            ->maxLength(255),

                                        TextInput::make('employee_data.permanent_address')
                                            ->label(__('hrppn.resources.employment.fields.permanent_address'))
                                            ->maxLength(500),
                                    ]),

                                Section::make(__('hrppn.resources.employment.sections.service'))
                                    ->description(__('hrppn.resources.employment.sections.service_desc'))
                                    ->icon('heroicon-o-briefcase')
                                    ->iconColor('info')
                                    ->compact()
                                    ->columns(['default' => 1, 'sm' => 2])
                                    ->schema([
                                        TextInput::make('staff_no')
                                            ->label(__('hrppn.resources.employment.fields.staff_no'))
                                            ->maxLength(40)
                                            ->unique(
                                                ignoreRecord: true,
                                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                                            )
                                            ->helperText(fn (string $operation): ?string => $operation === 'create'
                                                ? __('hrppn.resources.employment.helpers.staff_no_auto')
                                                : null),

                                        Select::make('status')
                                            ->label(__('hrppn.resources.employment.fields.status'))
                                            ->options(EmploymentStatus::options())
                                            ->default(EmploymentStatus::Active->value)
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

                                        OrganizationQuickSelect::configurePositionSelect(
                                            Select::make('position_id')
                                                ->label(__('hrppn.resources.employment.fields.position'))
                                                ->relationship('position', 'name_ms')
                                                ->getOptionLabelFromRecordUsing(fn (Position $record): string => $record->localized_name)
                                                ->searchable(['name_ms', 'name_en'])
                                                ->preload(),
                                        ),

                                        Select::make('employment_type_id')
                                            ->label(__('hrppn.resources.employment.fields.employment_type'))
                                            ->relationship('employmentType', 'name_ms')
                                            ->getOptionLabelFromRecordUsing(fn (EmploymentType $record): string => $record->localized_name)
                                            ->searchable(['name_ms', 'name_en'])
                                            ->preload()
                                            ->required(),

                                        DatePicker::make('joined_at')
                                            ->label(__('hrppn.resources.employment.fields.joined_at'))
                                            ->displayFormat('d/m/Y')
                                            ->default(now())
                                            ->required(),

                                        TextInput::make('current_basic_salary_rm')
                                            ->label(__('hrppn.resources.employment.fields.current_basic_salary_rm'))
                                            ->numeric()
                                            ->prefix('RM')
                                            ->minValue(0)
                                            ->required()
                                            ->disabledOn('edit'),

                                        Select::make('supervisor_employment_id')
                                            ->label(__('hrppn.resources.employment.fields.supervisor'))
                                            ->relationship('supervisor', 'staff_no')
                                            ->searchable(),
                                    ]),
                            ]),
                    ]),

                Section::make(__('hrppn.resources.employment.sections.statutory_bank'))
                    ->description(__('hrppn.resources.employment.sections.statutory_bank_desc'))
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->iconColor('gray')
                    ->compact()
                    ->collapsed()
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                    ->schema([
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
                            ->options(PcbCategory::options()),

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

                        Select::make('acting_supervisor_employment_id')
                            ->label(__('hrppn.resources.employment.fields.acting_supervisor'))
                            ->relationship('actingSupervisor', 'staff_no')
                            ->searchable(),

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

                        Select::make('grade_id')
                            ->label(__('hrppn.resources.employment.fields.grade'))
                            ->relationship('grade', 'code')
                            ->searchable()
                            ->preload(),

                        Select::make('employee_data.gender')
                            ->label(__('hrppn.resources.employment.fields.gender'))
                            ->options(Gender::options()),

                        Select::make('employee_data.marital_status')
                            ->label(__('hrppn.resources.employment.fields.marital_status'))
                            ->options(MaritalStatus::options()),

                        DatePicker::make('employee_data.date_of_birth')
                            ->label(__('hrppn.resources.employment.fields.date_of_birth'))
                            ->displayFormat('d/m/Y'),

                        TextInput::make('employee_data.old_ic_no')
                            ->label(__('hrppn.resources.employment.fields.old_ic_no'))
                            ->maxLength(40),

                        Select::make('employee_data.ic_color')
                            ->label(__('hrppn.resources.employment.fields.ic_color'))
                            ->options(IcColor::options()),

                        TextInput::make('employee_data.place_of_birth')
                            ->label(__('hrppn.resources.employment.fields.place_of_birth'))
                            ->maxLength(120),

                        TextInput::make('employee_data.passport_no')
                            ->label(__('hrppn.resources.employment.fields.passport_no'))
                            ->maxLength(60),

                        Select::make('employee_data.race')
                            ->label(__('hrppn.resources.employment.fields.race'))
                            ->options(Employee::raceOptions())
                            ->searchable(),

                        Select::make('employee_data.religion')
                            ->label(__('hrppn.resources.employment.fields.religion'))
                            ->options(Employee::religionOptions())
                            ->searchable(),

                        Select::make('employee_data.blood_type')
                            ->label(__('hrppn.resources.employment.fields.blood_type'))
                            ->options(BloodType::options()),

                        Select::make('employee_data.education_level')
                            ->label(__('hrppn.resources.employment.fields.education_level'))
                            ->options(EducationLevel::options()),

                        TextInput::make('employee_data.family_members_count')
                            ->label(__('hrppn.resources.employment.fields.family_members_count'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(99),

                        TextInput::make('employee_data.nationality')
                            ->label(__('hrppn.resources.employment.fields.nationality'))
                            ->default('Malaysia')
                            ->maxLength(60),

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

                        Textarea::make('employee_data.correspondence_address')
                            ->label(__('hrppn.resources.employment.fields.correspondence_address'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('staff_no')
            ->recordUrl(function (Employment $record): string {
                if (self::isHqStateWideView()) {
                    return self::getUrl('view', [
                        'record' => $record,
                        'tenant' => $record->branch ?? Filament::getTenant(),
                    ]);
                }

                return self::getUrl('view', ['record' => $record]);
            })
            ->columns([
                TextColumn::make('branch.code')
                    ->label(__('hrppn.resources.employment.fields.branch'))
                    ->badge()
                    ->color(fn (Employment $record): string => $record->branch?->type === BranchType::PPN ? 'warning' : 'primary')
                    ->tooltip(fn (Employment $record): ?string => $record->branch?->name)
                    ->sortable()
                    ->visible(fn (): bool => self::isHqStateWideView()),

                TextColumn::make('staff_no')
                    ->label(__('hrppn.resources.employment.fields.staff_no'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                ImageColumn::make('employee.photo_path')
                    ->label(__('hrppn.resources.employment.fields.photo'))
                    ->disk('public')
                    ->getStateUsing(function (Employment $record): ?string {
                        $record->employee->ensurePhotoExistsOnDisk();

                        return $record->employee->photo_path;
                    })
                    ->defaultImageUrl(fn (Employment $record): string => self::buildInitialsAvatarDataUri($record->employee->full_name))
                    ->square()
                    ->imageSize(44)
                    ->alignment(Alignment::Center)
                    ->extraImgAttributes([
                        'class' => 'hrppn-table-avatar',
                    ])
                    ->toggleable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.employment.fields.full_name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('ic_display')
                    ->label(__('hrppn.resources.employment.fields.masked_ic'))
                    ->state(fn (Employment $record): string => self::canViewUnmaskedSensitiveData()
                        ? ($record->employee->ic_no ?? '-')
                        : $record->employee->masked_ic),

                TextColumn::make('department.localized_name')
                    ->label(__('hrppn.resources.employment.fields.department'))
                    ->placeholder('-'),

                TextColumn::make('position.localized_name')
                    ->label(__('hrppn.resources.employment.fields.position'))
                    ->placeholder('-'),

                TextColumn::make('employmentType.localized_name')
                    ->label(__('hrppn.resources.employment.fields.employment_type'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('current_basic_salary_sen')
                    ->label(__('hrppn.resources.employment.fields.current_basic_salary_rm'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.employment.fields.status'))
                    ->badge()
                    ->color(fn (EmploymentStatus $state): string => $state->color()),

                IconColumn::make('is_archived')
                    ->label(__('hrppn.resources.employment.fields.is_archived'))
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.employment.fields.status'))
                    ->options(EmploymentStatus::options()),
                SelectFilter::make('department_id')
                    ->label(__('hrppn.resources.employment.fields.department'))
                    ->relationship('department', 'name_ms')
                    ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->localized_name),
                SelectFilter::make('employment_type_id')
                    ->label(__('hrppn.resources.employment.fields.employment_type'))
                    ->relationship('employmentType', 'name_ms')
                    ->getOptionLabelFromRecordUsing(fn (EmploymentType $record): string => $record->localized_name),
                TernaryFilter::make('is_archived')
                    ->label(__('hrppn.resources.employment.fields.is_archived'))
                    ->default(false),
            ])
            ->recordActions([
                ViewAction::make()
                    ->url(fn (Employment $record): string => self::getUrl('view', [
                        'record' => $record,
                        'tenant' => self::isHqStateWideView() ? ($record->branch ?? Filament::getTenant()) : Filament::getTenant(),
                    ])),
                EditAction::make()
                    ->visible(fn (Employment $record): bool => ! $record->is_archived)
                    ->url(fn (Employment $record): string => self::getUrl('edit', [
                        'record' => $record,
                        'tenant' => self::isHqStateWideView() ? ($record->branch ?? Filament::getTenant()) : Filament::getTenant(),
                    ])),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationGroup::make(__('hrppn.resources.employment.tabs.service_salary'), [
                ServiceEventsRelationManager::class,
                SalaryHistoriesRelationManager::class,
            ])->icon('heroicon-o-briefcase'),

            RelationGroup::make(__('hrppn.resources.employment.tabs.allowances_deductions'), [
                AllowancesRelationManager::class,
                DeductionsRelationManager::class,
            ])->icon('heroicon-o-banknotes'),

            DocumentsRelationManager::class,

            RelationGroup::make(__('hrppn.resources.employment.tabs.family_emergency'), [
                SpousesRelationManager::class,
                ChildrenRelationManager::class,
                EmergencyContactsRelationManager::class,
            ])->icon('heroicon-o-users'),

            RelationGroup::make(__('hrppn.resources.employment.tabs.education_experience'), [
                TrainingsRelationManager::class,
                EducationsRelationManager::class,
                ExperiencesRelationManager::class,
            ])->icon('heroicon-o-academic-cap'),

            EquipmentsRelationManager::class,
            DisciplinaryRecordsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployments::route('/'),
            'create' => CreateEmployment::route('/create'),
            'view' => ViewEmployment::route('/{record}'),
            'edit' => EditEmployment::route('/{record}/edit'),
        ];
    }

    public static function canViewUnmaskedSensitiveData(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return $user->isStateWideUser() || $user->hasRole([
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]);
    }

    protected static function buildInitialsAvatarDataUri(?string $fullName): string
    {
        $initials = collect(preg_split('/\s+/', trim((string) $fullName)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');

        $label = $initials !== '' ? $initials : 'HR';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 88 88">'
            .'<rect width="88" height="88" rx="14" fill="#eef4ff"/>'
            .'<text x="44" y="51" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-size="30" font-weight="700" fill="#1d4ed8">'
            .htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</text>'
            .'</svg>';

        return 'data:image/svg+xml;charset=UTF-8,'.rawurlencode($svg);
    }
}
