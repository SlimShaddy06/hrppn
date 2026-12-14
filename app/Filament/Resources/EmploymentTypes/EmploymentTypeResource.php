<?php

declare(strict_types=1);

namespace App\Filament\Resources\EmploymentTypes;

use App\Filament\Resources\EmploymentTypes\Pages\CreateEmploymentType;
use App\Filament\Resources\EmploymentTypes\Pages\EditEmploymentType;
use App\Filament\Resources\EmploymentTypes\Pages\ListEmploymentTypes;
use App\Models\EmploymentType;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmploymentTypeResource extends Resource
{
    protected static ?string $model = EmploymentType::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 14;

    protected static ?string $recordTitleAttribute = 'name_ms';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.employment_type.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.employment_type.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.organization');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.employment_type.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.employment_type.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(ignoreRecord: true),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.employment_type.fields.is_active'))
                            ->default(true),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.employment_type.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.employment_type.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Toggle::make('is_epf_eligible')
                            ->label(__('hrppn.resources.employment_type.fields.is_epf_eligible'))
                            ->default(true),

                        Toggle::make('is_socso_eligible')
                            ->label(__('hrppn.resources.employment_type.fields.is_socso_eligible'))
                            ->default(true),

                        Toggle::make('is_eis_eligible')
                            ->label(__('hrppn.resources.employment_type.fields.is_eis_eligible'))
                            ->default(true),

                        Toggle::make('is_leave_eligible')
                            ->label(__('hrppn.resources.employment_type.fields.is_leave_eligible'))
                            ->default(true),

                        Toggle::make('is_allowance_eligible')
                            ->label(__('hrppn.resources.employment_type.fields.is_allowance_eligible'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.employment_type.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.employment_type.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                IconColumn::make('is_epf_eligible')
                    ->label(__('hrppn.resources.employment_type.fields.is_epf_eligible'))
                    ->boolean(),

                IconColumn::make('is_socso_eligible')
                    ->label(__('hrppn.resources.employment_type.fields.is_socso_eligible'))
                    ->boolean(),

                IconColumn::make('is_eis_eligible')
                    ->label(__('hrppn.resources.employment_type.fields.is_eis_eligible'))
                    ->boolean(),

                IconColumn::make('is_leave_eligible')
                    ->label(__('hrppn.resources.employment_type.fields.is_leave_eligible'))
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.employment_type.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmploymentTypes::route('/'),
            'create' => CreateEmploymentType::route('/create'),
            'edit' => EditEmploymentType::route('/{record}/edit'),
        ];
    }
}
