<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MalaysianIcParser;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $tenantOwnershipRelationshipName = 'branches';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.user.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.user.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.security');
    }

    public static function canViewAny(): bool
    {
        return parent::canViewAny() && User::isCurrentSuperAdmin();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && User::isCurrentSuperAdmin();
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $branchId = app(BranchContext::class)->id();

        if ($branchId !== null) {
            $query->whereHas('branches', fn (Builder $branchQuery): Builder => $branchQuery->whereKey($branchId));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.user.sections.account'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('hrppn.resources.user.fields.name'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('email')
                            ->label(__('hrppn.resources.user.fields.email'))
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        TextInput::make('ic_no')
                            ->label(__('hrppn.resources.user.fields.ic_no'))
                            ->helperText(__('hrppn.resources.user.fields.ic_no_helper'))
                            ->placeholder('900512-11-5123')
                            ->maxLength(20)
                            ->nullable()
                            ->rule(static function (?User $record): Closure {
                                return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    if (! is_string($value) || trim($value) === '') {
                                        return;
                                    }

                                    $digits = MalaysianIcParser::normalize($value);
                                    if ($digits === '') {
                                        $fail(__('validation.regex', ['attribute' => __('hrppn.resources.user.fields.ic_no')]));

                                        return;
                                    }

                                    $exists = User::query()
                                        ->withoutGlobalScopes()
                                        ->where('ic_no_hash', MalaysianIcParser::hash($digits))
                                        ->when($record !== null, fn ($q) => $q->whereKeyNot($record->getKey()))
                                        ->exists();

                                    if ($exists) {
                                        $fail(__('validation.unique', ['attribute' => __('hrppn.resources.user.fields.ic_no')]));
                                    }
                                };
                            }),

                        TextInput::make('password')
                            ->label(__('hrppn.resources.user.fields.password'))
                            ->password()
                            ->revealable()
                            ->rule(Password::defaults())
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create'),

                        Select::make('locale')
                            ->label(__('hrppn.resources.user.fields.locale'))
                            ->options(config('hrppn.locales', ['ms' => 'Bahasa Melayu', 'en' => 'English']))
                            ->default('ms')
                            ->required(),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.user.fields.is_active'))
                            ->default(true),
                    ]),

                Section::make(__('hrppn.resources.user.sections.access'))
                    ->columns(2)
                    ->schema([
                        Select::make('role_name')
                            ->label(__('hrppn.resources.user.fields.role'))
                            ->options(function (): array {
                                /** @var User|null $actor */
                                $actor = Auth::user();
                                $tenant = Filament::getTenant();
                                $options = SystemRole::options();

                                if ($actor === null || ! $actor->isSuperAdmin()) {
                                    unset($options[SystemRole::SuperAdmin->value]);

                                    if ($tenant instanceof Branch && $tenant->type === BranchType::PPN) {
                                        unset($options[SystemRole::BranchAdmin->value]);
                                    } else {
                                        unset($options[SystemRole::HrPpn->value]);
                                    }
                                }

                                return $options;
                            })
                            ->required()
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if ($record === null) {
                                    return;
                                }

                                $component->state($record->getRoleNames()->first());
                            })
                            ->dehydrated(true),

                        Select::make('branches')
                            ->label(__('hrppn.resources.user.fields.branches'))
                            ->options(function (): array {
                                /** @var User|null $actor */
                                $actor = Auth::user();
                                $tenant = Filament::getTenant();

                                $query = Branch::query()->orderBy('code');

                                if ($actor !== null && ! $actor->isStateWideUser() && $tenant instanceof Branch) {
                                    $query->whereKey($tenant->getKey());
                                }

                                /** @var array<int|string, string> $options */
                                $options = $query->pluck('name', 'id')->all();

                                return $options;
                            })
                            ->multiple()
                            ->default(function (): array {
                                $tenant = Filament::getTenant();

                                return $tenant instanceof Branch ? [(string) $tenant->getKey()] : [];
                            })
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if ($record === null) {
                                    return;
                                }

                                $component->state(
                                    $record->branches()
                                        ->pluck('branches.id')
                                        ->map(static fn (mixed $id): string => (string) $id)
                                        ->all(),
                                );
                            })
                            ->saveRelationshipsUsing(function (User $record, mixed $state): void {
                                /** @var User|null $actor */
                                $actor = Auth::user();
                                $tenant = Filament::getTenant();

                                if ($actor !== null && ! $actor->isStateWideUser() && $tenant instanceof Branch) {
                                    $record->branches()->sync([$tenant->getKey()]);

                                    return;
                                }

                                /** @var list<int> $branchIds */
                                $branchIds = collect(is_array($state) ? $state : [])
                                    ->filter(static fn (mixed $id): bool => filled($id))
                                    ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
                                    ->filter(static fn (int $id): bool => $id > 0)
                                    ->values()
                                    ->all();

                                if ($branchIds === [] && $tenant instanceof Branch) {
                                    $branchIds = [$tenant->getKey()];
                                }

                                $record->branches()->sync($branchIds);
                            })
                            ->dehydrated(false)
                            ->required(),

                        Select::make('employee_id')
                            ->label(__('hrppn.resources.user.fields.linked_employee'))
                            ->helperText(__('hrppn.resources.user.fields.linked_employee_helper'))
                            ->options(function (?User $record): array {
                                $tenant = Filament::getTenant();
                                /** @var User|null $actor */
                                $actor = Auth::user();

                                return Employee::query()
                                    ->where(function ($query) use ($record): void {
                                        $query->whereNull('user_id');
                                        if ($record !== null) {
                                            $query->orWhere('user_id', $record->getKey());
                                        }
                                    })
                                    ->whereHas('employments', function (Builder $query) use ($tenant, $actor): void {
                                        $query->where('is_archived', false);

                                        if (($actor === null || ! $actor->isStateWideUser()) && $tenant instanceof Branch) {
                                            $query->where('branch_id', $tenant->getKey());
                                        }
                                    })
                                    ->with('activeEmployment')
                                    ->orderBy('full_name')
                                    ->get()
                                    ->mapWithKeys(function (Employee $emp): array {
                                        $staffNo = $emp->activeEmployment?->staff_no;

                                        return [$emp->getKey() => $staffNo !== null ? "{$staffNo} — {$emp->full_name}" : $emp->full_name];
                                    })
                                    ->all();
                            })
                            ->searchable()
                            ->nullable()
                            ->afterStateHydrated(function (Select $component, ?User $record): void {
                                if ($record === null) {
                                    return;
                                }

                                $component->state($record->employee?->getKey());
                            })
                            ->dehydrated(true)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
                $rolesTable = config('permission.table_names.roles', 'roles');
                $teamKey = config('permission.column_names.team_foreign_key', 'branch_id');
                $branchId = app(BranchContext::class)->id();
                $adminRoles = [
                    SystemRole::SuperAdmin->value,
                    SystemRole::HrPpn->value,
                    SystemRole::BranchAdmin->value,
                ];

                return $query->whereExists(function ($subQuery) use ($modelHasRolesTable, $rolesTable, $teamKey, $branchId, $adminRoles): void {
                    $subQuery->selectRaw('1')
                        ->from($modelHasRolesTable)
                        ->join($rolesTable, "{$rolesTable}.id", '=', "{$modelHasRolesTable}.role_id")
                        ->whereColumn("{$modelHasRolesTable}.model_id", 'users.id')
                        ->where("{$modelHasRolesTable}.model_type", (new User)->getMorphClass())
                        ->whereIn("{$rolesTable}.name", $adminRoles)
                        ->when(
                            $branchId !== null,
                            fn ($q) => $q->where(function ($branchScope) use ($modelHasRolesTable, $rolesTable, $teamKey, $branchId): void {
                                $branchScope->where("{$modelHasRolesTable}.{$teamKey}", $branchId)
                                    ->orWhere("{$rolesTable}.name", SystemRole::SuperAdmin->value);
                            }),
                        );
                });
            })
            ->columns([
                TextColumn::make('name')
                    ->label(__('hrppn.resources.user.fields.name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label(__('hrppn.resources.user.fields.email'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('branches.code')
                    ->label(__('hrppn.resources.user.fields.branches'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.user.fields.linked_employee'))
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('roles.name')
                    ->label(__('hrppn.resources.user.fields.role'))
                    ->badge()
                    ->formatStateUsing(function (?string $state): string {
                        if ($state === null) {
                            return '-';
                        }

                        return SystemRole::tryFrom($state)?->getLabel() ?? $state;
                    })
                    ->color('primary'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.user.fields.is_active'))
                    ->boolean(),

                IconColumn::make('two_factor_enabled')
                    ->label(__('hrppn.resources.user.fields.two_factor_status'))
                    ->state(fn (User $record): bool => $record->hasTwoFactorEnabled())
                    ->boolean()
                    ->visible(fn (): bool => Filament::hasMultiFactorAuthentication()),

                TextColumn::make('last_login_at')
                    ->label(__('hrppn.resources.user.fields.last_login_at'))
                    ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i'))
                    ->placeholder('-'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('hrppn.resources.user.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
