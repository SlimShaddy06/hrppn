<?php

declare(strict_types=1);

namespace App\Filament\Resources\StatutoryRateTables;

use App\Filament\Resources\StatutoryRateTables\Pages\ListStatutoryRateTables;
use App\Filament\Resources\StatutoryRateTables\Pages\ViewStatutoryRateTable;
use App\Filament\Resources\StatutoryRateTables\RelationManagers\RowsRelationManager;
use App\Models\StatutoryRateTable;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StatutoryRateTableResource extends Resource
{
    protected static ?string $model = StatutoryRateTable::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?int $navigationSort = 23;

    protected static ?string $recordTitleAttribute = 'name_ms';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.statutory_rate_table.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.statutory_rate_table.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.statutory_rate_table.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('scheme')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.scheme'))
                            ->disabled(),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.is_active'))
                            ->disabled(),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.name_ms'))
                            ->disabled(),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.name_en'))
                            ->disabled(),

                        DatePicker::make('effective_from')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.effective_from'))
                            ->disabled(),

                        DatePicker::make('effective_to')
                            ->label(__('hrppn.resources.statutory_rate_table.fields.effective_to'))
                            ->disabled(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('scheme')
                    ->label(__('hrppn.resources.statutory_rate_table.fields.scheme'))
                    ->badge()
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.statutory_rate_table.fields.name')),

                TextColumn::make('effective_from')
                    ->label(__('hrppn.resources.statutory_rate_table.fields.effective_from'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),

                TextColumn::make('rows_count')
                    ->label(__('hrppn.resources.statutory_rate_table.fields.rows_count'))
                    ->counts('rows')
                    ->badge()
                    ->color('gray'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.statutory_rate_table.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RowsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStatutoryRateTables::route('/'),
            'view' => ViewStatutoryRateTable::route('/{record}'),
        ];
    }
}
