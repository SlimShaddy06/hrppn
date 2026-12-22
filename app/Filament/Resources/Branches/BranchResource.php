<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches;

use App\Enums\BranchType;
use App\Enums\DayOfWeek;
use App\Enums\TerengganuDistrict;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Models\Branch;
use App\Models\User;
use App\Support\MalaysianIcParser;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.branch.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.branch.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.organization');
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null && ! $user->isStateWideUser()) {
            $query->whereHas('users', fn (Builder $userQuery): Builder => $userQuery->whereKey($user->getKey()));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.branch.sections.identity'))
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label(__('hrppn.resources.branch.fields.type'))
                            ->options(BranchType::options())
                            ->required()
                            ->default(BranchType::PPK->value)
                            ->disabled(fn (string $operation): bool => $operation === 'edit' && ! User::isCurrentSuperAdmin()),

                        TextInput::make('code')
                            ->label(__('hrppn.resources.branch.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (string $operation): bool => $operation === 'edit' && ! User::isCurrentSuperAdmin()),

                        TextInput::make('name')
                            ->label(__('hrppn.resources.branch.fields.name'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Select::make('district')
                            ->label(__('hrppn.resources.branch.fields.district'))
                            ->options(TerengganuDistrict::options())
                            ->searchable(),

                        TextInput::make('phone')
                            ->label(__('hrppn.resources.branch.fields.phone'))
                            ->tel()
                            ->maxLength(50),

                        TextInput::make('email')
                            ->label(__('hrppn.resources.branch.fields.email'))
                            ->email()
                            ->maxLength(255),

                        FileUpload::make('logo_path')
                            ->label(__('hrppn.resources.branch.fields.logo_path'))
                            ->disk('public')
                            ->directory('branch-logos')
                            ->image()
                            ->maxSize(2048),

                        Textarea::make('address')
                            ->label(__('hrppn.resources.branch.fields.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make(__('hrppn.resources.branch.sections.statutory'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('epf_employer_no')
                            ->label(__('hrppn.resources.branch.fields.epf_employer_no'))
                            ->maxLength(50),

                        TextInput::make('socso_employer_no')
                            ->label(__('hrppn.resources.branch.fields.socso_employer_no'))
                            ->maxLength(50),

                        TextInput::make('lhdn_employer_no')
                            ->label(__('hrppn.resources.branch.fields.lhdn_employer_no'))
                            ->maxLength(50),

                        TextInput::make('hrdf_no')
                            ->label(__('hrppn.resources.branch.fields.hrdf_no'))
                            ->maxLength(50),
                    ]),

                Section::make(__('hrppn.resources.branch.sections.schedule'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('state_code')
                            ->label(__('hrppn.resources.branch.fields.state_code'))
                            ->default(config('hrppn.organization.state_code', 'TRG'))
                            ->required()
                            ->maxLength(10),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.branch.fields.is_active'))
                            ->default(true),

                        CheckboxList::make('weekend_days')
                            ->label(__('hrppn.resources.branch.fields.weekend_days'))
                            ->helperText(__('hrppn.resources.branch.helpers.weekend_days'))
                            ->options(DayOfWeek::options())
                            ->default(config('hrppn.organization.default_weekend_days', ['friday', 'saturday']))
                            ->columns(4)
                            ->required()
                            ->columnSpanFull(),

                        View::make('filament.resources.branches.location-picker')
                            ->columnSpanFull(),

                        TextInput::make('latitude')
                            ->label(__('hrppn.resources.branch.fields.latitude'))
                            ->numeric()
                            ->step(0.000001),

                        TextInput::make('longitude')
                            ->label(__('hrppn.resources.branch.fields.longitude'))
                            ->numeric()
                            ->step(0.000001),

                        TextInput::make('geofence_radius_meters')
                            ->label(__('hrppn.resources.branch.fields.geofence_radius_meters'))
                            ->numeric()
                            ->minValue(50)
                            ->default(200),
                    ]),

                Section::make(__('hrppn.resources.branch.sections.admin_account'))
                    ->description(__('hrppn.resources.branch.helpers.admin_account'))
                    ->visibleOn('create')
                    ->columns(2)
                    ->schema([
                        Toggle::make('create_branch_admin')
                            ->label(__('hrppn.resources.branch.fields.create_branch_admin'))
                            ->default(true)
                            ->live()
                            ->columnSpanFull(),

                        TextInput::make('admin_name')
                            ->label(__('hrppn.resources.branch.fields.admin_name'))
                            ->helperText(__('hrppn.resources.branch.helpers.admin_name'))
                            ->maxLength(255)
                            ->visible(fn (Get $get): bool => (bool) $get('create_branch_admin')),

                        TextInput::make('admin_ic_no')
                            ->label(__('hrppn.resources.branch.fields.admin_ic_no'))
                            ->placeholder('900512-11-5123')
                            ->maxLength(20)
                            ->required(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->rule(static function (): Closure {
                                return static function (string $attribute, mixed $value, Closure $fail): void {
                                    if (! is_string($value) || trim($value) === '') {
                                        return;
                                    }

                                    $digits = MalaysianIcParser::normalize($value);
                                    if ($digits === '') {
                                        $fail(__('validation.regex', ['attribute' => __('hrppn.resources.branch.fields.admin_ic_no')]));

                                        return;
                                    }

                                    $exists = User::query()
                                        ->withoutGlobalScopes()
                                        ->where('ic_no_hash', MalaysianIcParser::hash($digits))
                                        ->exists();

                                    if ($exists) {
                                        $fail(__('validation.unique', ['attribute' => __('hrppn.resources.branch.fields.admin_ic_no')]));
                                    }
                                };
                            }),

                        TextInput::make('admin_email')
                            ->label(__('hrppn.resources.branch.fields.admin_email'))
                            ->email()
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->unique(table: 'users', column: 'email', ignoreRecord: false),

                        TextInput::make('admin_password')
                            ->label(__('hrppn.resources.branch.fields.admin_password'))
                            ->password()
                            ->revealable()
                            ->rule(Password::defaults())
                            ->same('admin_password_confirmation')
                            ->required(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_branch_admin')),

                        TextInput::make('admin_password_confirmation')
                            ->label(__('hrppn.resources.branch.fields.admin_password_confirmation'))
                            ->password()
                            ->revealable()
                            ->dehydrated(false)
                            ->required(fn (Get $get): bool => (bool) $get('create_branch_admin'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_branch_admin')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.branch.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label(__('hrppn.resources.branch.fields.name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('type')
                    ->label(__('hrppn.resources.branch.fields.type'))
                    ->badge()
                    ->color(fn (BranchType $state): string => $state === BranchType::PPN ? 'warning' : 'success'),

                TextColumn::make('district')
                    ->label(__('hrppn.resources.branch.fields.district'))
                    ->sortable(),

                TextColumn::make('epf_employer_no')
                    ->label(__('hrppn.resources.branch.fields.epf_employer_no'))
                    ->toggleable(),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.branch.fields.is_active'))
                    ->boolean(),

                TextColumn::make('updated_at')
                    ->label(__('hrppn.common.updated_at'))
                    ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('hrppn.resources.branch.fields.type'))
                    ->options(BranchType::options()),
                SelectFilter::make('district')
                    ->label(__('hrppn.resources.branch.fields.district'))
                    ->options(TerengganuDistrict::options()),
                TernaryFilter::make('is_active')
                    ->label(__('hrppn.resources.branch.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
