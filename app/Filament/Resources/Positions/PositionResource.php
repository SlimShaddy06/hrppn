<?php

declare(strict_types=1);

namespace App\Filament\Resources\Positions;

use App\Filament\Resources\Positions\Pages\CreatePosition;
use App\Filament\Resources\Positions\Pages\EditPosition;
use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Models\Department;
use App\Models\Position;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\EditAction;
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
use Illuminate\Validation\Rules\Unique;

class PositionResource extends Resource
{
    protected static ?string $model = Position::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'name_ms';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.position.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.position.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.organization');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.position.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.position.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                            ),

                        Select::make('department_id')
                            ->label(__('hrppn.resources.position.fields.department'))
                            ->relationship('department', 'name_ms')
                            ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->localized_name)
                            ->searchable(['name_ms', 'name_en'])
                            ->preload(),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.position.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.position.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Select::make('grade_id')
                            ->label(__('hrppn.resources.position.fields.grade'))
                            ->relationship('grade', 'code')
                            ->searchable()
                            ->preload(),

                        TextInput::make('approved_headcount')
                            ->label(__('hrppn.resources.position.fields.approved_headcount'))
                            ->numeric()
                            ->minValue(0)
                            ->default(1)
                            ->required(),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.position.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.position.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.position.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                TextColumn::make('department.localized_name')
                    ->label(__('hrppn.resources.position.fields.department'))
                    ->placeholder('-'),

                TextColumn::make('grade.code')
                    ->label(__('hrppn.resources.position.fields.grade'))
                    ->placeholder('-'),

                TextColumn::make('approved_headcount')
                    ->label(__('hrppn.resources.position.fields.approved_headcount'))
                    ->numeric(),

                TextColumn::make('filled_count')
                    ->label(__('hrppn.resources.position.fields.filled_count'))
                    ->state(fn (Position $record): int => $record->filledHeadcount()),

                TextColumn::make('vacancy_count')
                    ->label(__('hrppn.resources.position.fields.vacancy_count'))
                    ->state(fn (Position $record): int => $record->vacancyCount())
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'success'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.position.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('hrppn.resources.position.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPositions::route('/'),
            'create' => CreatePosition::route('/create'),
            'edit' => EditPosition::route('/{record}/edit'),
        ];
    }
}
