<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicHolidays;

use App\Enums\SystemRole;
use App\Filament\Resources\PublicHolidays\Pages\CreatePublicHoliday;
use App\Filament\Resources\PublicHolidays\Pages\EditPublicHoliday;
use App\Filament\Resources\PublicHolidays\Pages\ListPublicHolidays;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class PublicHolidayResource extends Resource
{
    protected static ?string $model = PublicHoliday::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 18;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.public_holiday.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.public_holiday.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.leave');
    }

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null
            && static::canViewAny()
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    /**
     * @return Builder<PublicHoliday>
     */
    public static function getEloquentQuery(): Builder
    {
        return PublicHoliday::query()->forBranch(app(BranchContext::class)->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.public_holiday.label'))
                    ->columns(2)
                    ->schema([
                        DatePicker::make('date')
                            ->label(__('hrppn.resources.public_holiday.fields.date'))
                            ->required(),

                        TextInput::make('state_code')
                            ->label(__('hrppn.resources.public_holiday.fields.state_code'))
                            ->default('TRG')
                            ->maxLength(10),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.public_holiday.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.public_holiday.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Toggle::make('is_recurring')
                            ->label(__('hrppn.resources.public_holiday.fields.is_recurring'))
                            ->default(true),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.public_holiday.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'asc')
            ->columns([
                TextColumn::make('date')
                    ->label(__('hrppn.resources.public_holiday.fields.date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.public_holiday.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                TextColumn::make('state_code')
                    ->label(__('hrppn.resources.public_holiday.fields.state_code'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('scope_display')
                    ->label(__('hrppn.resources.public_holiday.fields.scope'))
                    ->state(fn (PublicHoliday $record): string => $record->branch_id !== null ? $record->branch->code : __('hrppn.resources.public_holiday.fields.scope_global'))
                    ->badge()
                    ->color(fn (PublicHoliday $record): string => $record->branch_id === null ? 'info' : 'primary'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.public_holiday.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublicHolidays::route('/'),
            'create' => CreatePublicHoliday::route('/create'),
            'edit' => EditPublicHoliday::route('/{record}/edit'),
        ];
    }
}
