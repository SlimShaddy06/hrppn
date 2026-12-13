<?php

declare(strict_types=1);

namespace App\Filament\Resources\Units;

use App\Filament\Resources\Units\Pages\CreateUnit;
use App\Filament\Resources\Units\Pages\EditUnit;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Models\Unit;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    protected static ?int $navigationSort = 12;

    protected static ?string $recordTitleAttribute = 'name_ms';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.unit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.unit.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.organization');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.unit.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('department_id')
                            ->label(__('hrppn.resources.unit.fields.department'))
                            ->relationship('department', 'name_ms')
                            ->searchable()
                            ->preload()
                            ->required(),

                        TextInput::make('code')
                            ->label(__('hrppn.resources.unit.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                                    ->where('branch_id', app(BranchContext::class)->id())
                                    ->where('department_id', $get('department_id')),
                            ),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.unit.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.unit.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.unit.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.unit.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('department.name_ms')
                    ->label(__('hrppn.resources.unit.fields.department'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name_ms')
                    ->label(__('hrppn.resources.unit.fields.name_ms'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name_en')
                    ->label(__('hrppn.resources.unit.fields.name_en'))
                    ->toggleable(),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.unit.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('hrppn.resources.unit.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnits::route('/'),
            'create' => CreateUnit::route('/create'),
            'edit' => EditUnit::route('/{record}/edit'),
        ];
    }
}
