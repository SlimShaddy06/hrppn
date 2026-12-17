<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Actions;

use App\Actions\Employee\RegisterStaffAction;
use App\Actions\Employee\SyncStaffUserAccountAction;
use App\Enums\EmploymentStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Filament\Resources\Employments\Support\OrganizationQuickSelect;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\User;
use App\Support\MalaysianIcParser;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

final class AddStaffModalAction
{
    public static function make(): Action
    {
        return Action::make('addStaff')
            ->label(__('hrppn.resources.employment.quick_create.button'))
            ->icon('heroicon-o-plus')
            ->color('primary')
            ->visible(fn (): bool => EmploymentResource::canCreate())
            ->modalHeading(__('hrppn.resources.employment.quick_create.modal_title'))
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel(__('hrppn.resources.employment.quick_create.submit_button'))
            ->modalFooterActionsAlignment(Alignment::Start)
            ->schema(function (): array {
                $tenant = Filament::getTenant();
                /** @var User|null $actor */
                $actor = Auth::user();
                $defaultEmploymentTypeId = EmploymentType::query()
                    ->where('code', 'PERMANENT')
                    ->value('id');

                return [
                    Section::make(__('hrppn.resources.employment.quick_create.personal_section'))
                        ->description(__('hrppn.resources.employment.quick_create.personal_section_desc'))
                        ->compact()
                        ->columns(['default' => 1, 'sm' => 2])
                        ->schema([
                            TextInput::make('full_name')
                                ->label(__('hrppn.resources.employment.fields.full_name'))
                                ->required()
                                ->maxLength(255),

                            TextInput::make('ic_no')
                                ->label(__('hrppn.resources.employment.fields.ic_no'))
                                ->placeholder('900512-11-5123')
                                ->required()
                                ->maxLength(20)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    $set('login_ic_preview', filled($state) ? MalaysianIcParser::normalize($state) : null);
                                })
                                ->rule(static function () use ($tenant): Closure {
                                    return static function (string $attribute, mixed $value, Closure $fail) use ($tenant): void {
                                        if (! $tenant instanceof Branch || ! is_string($value) || trim($value) === '') {
                                            return;
                                        }

                                        $hash = MalaysianIcParser::hash($value);
                                        $exists = Employee::query()
                                            ->where('ic_no_hash', $hash)
                                            ->whereHas('employments', fn ($q) => $q->withoutGlobalScope('branch')->where('branch_id', $tenant->getKey()))
                                            ->exists();

                                        if ($exists) {
                                            $fail(__('hrppn.resources.employment.quick_create.duplicate_ic_in_branch'));
                                        }
                                    };
                                }),

                            TextInput::make('phone')
                                ->label(__('hrppn.resources.employment.fields.phone'))
                                ->tel()
                                ->required()
                                ->maxLength(50),

                            TextInput::make('personal_email')
                                ->label(__('hrppn.resources.employment.fields.personal_email'))
                                ->email()
                                ->maxLength(255)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                    if (filled($state) && blank($get('email'))) {
                                        $set('email', mb_strtolower(trim($state)));
                                    }
                                }),

                            TextInput::make('staff_no')
                                ->label(__('hrppn.resources.employment.fields.staff_no'))
                                ->placeholder(__('hrppn.resources.employment.helpers.staff_no_auto'))
                                ->maxLength(40),

                            OrganizationQuickSelect::configureDepartmentSelect(
                                Select::make('department_id')
                                    ->label(__('hrppn.resources.employment.fields.department'))
                                    ->options(fn (): array => Department::query()
                                        ->orderBy('name_ms')
                                        ->get()
                                        ->pluck('localized_name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->required(),
                            ),

                            OrganizationQuickSelect::configurePositionSelect(
                                Select::make('position_id')
                                    ->label(__('hrppn.resources.employment.fields.position'))
                                    ->options(fn (): array => Position::query()
                                        ->orderBy('name_ms')
                                        ->get()
                                        ->pluck('localized_name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->required(),
                            ),

                            Select::make('employment_type_id')
                                ->label(__('hrppn.resources.employment.fields.employment_type'))
                                ->options(fn (): array => EmploymentType::query()
                                    ->orderBy('id')
                                    ->get()
                                    ->pluck('localized_name', 'id')
                                    ->all())
                                ->default($defaultEmploymentTypeId)
                                ->required(),

                            DatePicker::make('joined_at')
                                ->label(__('hrppn.resources.employment.fields.joined_at'))
                                ->displayFormat('d-M-Y')
                                ->default(now()->toDateString())
                                ->required(),

                            TextInput::make('current_basic_salary_rm')
                                ->label(__('hrppn.resources.employment.fields.current_basic_salary_rm'))
                                ->numeric()
                                ->prefix('RM')
                                ->minValue(0)
                                ->default('2500.00')
                                ->required(),

                            Select::make('status')
                                ->label(__('hrppn.resources.employment.fields.status'))
                                ->options(EmploymentStatus::options())
                                ->default(EmploymentStatus::Active->value)
                                ->required(),
                        ]),

                    Section::make(__('hrppn.resources.employment.quick_create.login_section'))
                        ->description(__('hrppn.resources.employment.quick_create.login_section_desc'))
                        ->compact()
                        ->columns(['default' => 1, 'sm' => 2])
                        ->schema([
                            Toggle::make('create_login_account')
                                ->label(__('hrppn.resources.employment.quick_create.create_login_toggle'))
                                ->default(true)
                                ->live()
                                ->columnSpanFull(),

                            TextInput::make('email')
                                ->label(__('hrppn.resources.employment.login_account.account_email'))
                                ->email()
                                ->maxLength(255)
                                ->helperText(__('hrppn.resources.employment.login_account.email_from_profile_helper'))
                                ->unique(table: 'users', column: 'email', ignoreRecord: false)
                                ->required(fn (Get $get): bool => (bool) $get('create_login_account') && blank($get('personal_email')))
                                ->visible(fn (Get $get): bool => (bool) $get('create_login_account')),

                            TextInput::make('login_ic_preview')
                                ->label(__('hrppn.resources.employment.login_account.login_ic_label'))
                                ->disabled()
                                ->dehydrated(false)
                                ->placeholder('900512115123')
                                ->helperText(__('hrppn.resources.employment.login_account.login_ic_helper'))
                                ->visible(fn (Get $get): bool => (bool) $get('create_login_account')),

                            Select::make('role_name')
                                ->label(__('hrppn.resources.employment.quick_create.user_role'))
                                ->options(fn (): array => $tenant instanceof Branch
                                    ? SyncStaffUserAccountAction::allowedRoleOptions($tenant, $actor)
                                    : SystemRole::options())
                                ->default(SystemRole::Staff->value)
                                ->required(fn (Get $get): bool => (bool) $get('create_login_account'))
                                ->visible(fn (Get $get): bool => (bool) $get('create_login_account')),

                            TextInput::make('password')
                                ->label(__('hrppn.resources.user.fields.password'))
                                ->password()
                                ->revealable()
                                ->rule(Password::defaults())
                                ->same('password_confirmation')
                                ->required(fn (Get $get): bool => (bool) $get('create_login_account'))
                                ->visible(fn (Get $get): bool => (bool) $get('create_login_account')),

                            TextInput::make('password_confirmation')
                                ->label(__('hrppn.resources.user.fields.password_confirmation'))
                                ->password()
                                ->revealable()
                                ->dehydrated(false)
                                ->required(fn (Get $get): bool => (bool) $get('create_login_account'))
                                ->visible(fn (Get $get): bool => (bool) $get('create_login_account')),
                        ]),
                ];
            })
            ->action(function (array $data): void {
                $tenant = Filament::getTenant();
                /** @var User|null $actor */
                $actor = Auth::user();

                if (! $tenant instanceof Branch || $actor === null) {
                    return;
                }

                $resolvedLoginEmail = filled($data['email'] ?? null)
                    ? (string) $data['email']
                    : (filled($data['personal_email'] ?? null) ? (string) $data['personal_email'] : '');

                $loginData = null;
                if (! empty($data['create_login_account']) && $resolvedLoginEmail !== '') {
                    $loginData = [
                        'name' => (string) $data['full_name'],
                        'email' => $resolvedLoginEmail,
                        'password' => isset($data['password']) ? (string) $data['password'] : null,
                        'role_name' => isset($data['role_name']) ? (string) $data['role_name'] : SystemRole::Staff->value,
                        'is_active' => true,
                    ];
                }

                $employment = app(RegisterStaffAction::class)->execute(
                    branch: $tenant,
                    employeeData: [
                        'full_name' => (string) $data['full_name'],
                        'ic_no' => (string) $data['ic_no'],
                        'phone' => (string) $data['phone'],
                        'personal_email' => filled($data['personal_email'] ?? null)
                            ? mb_strtolower(trim((string) $data['personal_email']))
                            : null,
                    ],
                    employmentData: [
                        'staff_no' => $data['staff_no'] ?? null,
                        'department_id' => $data['department_id'] ?? null,
                        'position_id' => $data['position_id'] ?? null,
                        'employment_type_id' => $data['employment_type_id'],
                        'joined_at' => $data['joined_at'],
                        'status' => $data['status'] ?? EmploymentStatus::Active->value,
                    ],
                    basicSalaryRm: is_string($data['current_basic_salary_rm']) || is_int($data['current_basic_salary_rm']) || is_float($data['current_basic_salary_rm'])
                        ? $data['current_basic_salary_rm']
                        : 0,
                    loginData: $loginData,
                    actor: $actor,
                );

                Notification::make()
                    ->title(__('hrppn.resources.employment.quick_create.created_notice', [
                        'name' => $employment->employee->full_name,
                        'staff_no' => $employment->staff_no,
                    ]))
                    ->success()
                    ->send();
            });
    }
}
