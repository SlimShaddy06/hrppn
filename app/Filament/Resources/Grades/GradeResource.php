<?php

declare(strict_types=1);

namespace App\Filament\Resources\Grades;

use App\Filament\Resources\Grades\Pages\CreateGrade;
use App\Filament\Resources\Grades\Pages\EditGrade;
use App\Filament\Resources\Grades\Pages\ListGrades;
use App\Models\Grade;
use App\Support\MoneyHelper;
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

class GradeResource extends Resource
{
    protected static ?string $model = Grade::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?int $navigationSort = 13;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.grade.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.grade.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.organization');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.grade.label'))
                    ->description(__('hrppn.resources.grade.helper'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.grade.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(ignoreRecord: true),

                        TextInput::make('sort_order')
                            ->label(__('hrppn.resources.grade.fields.sort_order'))
                            ->numeric()
                            ->default(0),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.grade.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.grade.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('min_salary_sen')
                            ->label(__('hrppn.resources.grade.fields.min_salary_rm'))
                            ->numeric()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? MoneyHelper::toRinggitString($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? MoneyHelper::toCents(is_string($state) || is_int($state) || is_float($state) ? $state : 0) : null),

                        TextInput::make('max_salary_sen')
                            ->label(__('hrppn.resources.grade.fields.max_salary_rm'))
                            ->numeric()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? MoneyHelper::toRinggitString($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? MoneyHelper::toCents(is_string($state) || is_int($state) || is_float($state) ? $state : 0) : null),

                        TextInput::make('kgt_sen')
                            ->label(__('hrppn.resources.grade.fields.kgt_rm'))
                            ->numeric()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? MoneyHelper::toRinggitString($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? MoneyHelper::toCents(is_string($state) || is_int($state) || is_float($state) ? $state : 0) : null),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.grade.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.grade.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.grade.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                TextColumn::make('min_salary_sen')
                    ->label(__('hrppn.resources.grade.fields.min_salary_rm'))
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? MoneyHelper::formatCents($state) : '-'),

                TextColumn::make('max_salary_sen')
                    ->label(__('hrppn.resources.grade.fields.max_salary_rm'))
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? MoneyHelper::formatCents($state) : '-'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.grade.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGrades::route('/'),
            'create' => CreateGrade::route('/create'),
            'edit' => EditGrade::route('/{record}/edit'),
        ];
    }
}
