<?php

declare(strict_types=1);

namespace App\Filament\Resources\DeductionTypes;

use App\Filament\Resources\DeductionTypes\Pages\CreateDeductionType;
use App\Filament\Resources\DeductionTypes\Pages\EditDeductionType;
use App\Filament\Resources\DeductionTypes\Pages\ListDeductionTypes;
use App\Models\DeductionType;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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

class DeductionTypeResource extends Resource
{
    protected static ?string $model = DeductionType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-minus-circle';

    protected static ?int $navigationSort = 22;

    protected static ?string $recordTitleAttribute = 'name_ms';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.deduction_type.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.deduction_type.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.deduction_type.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.deduction_type.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                            ),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.deduction_type.fields.is_active'))
                            ->default(true),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.deduction_type.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.deduction_type.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Toggle::make('reduces_pcb_taxable')
                            ->label(__('hrppn.resources.deduction_type.fields.is_pre_tax'))
                            ->default(false),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.deduction_type.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.deduction_type.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                IconColumn::make('reduces_pcb_taxable')
                    ->label(__('hrppn.resources.deduction_type.fields.is_pre_tax'))
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.deduction_type.fields.is_active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('hrppn.resources.deduction_type.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeductionTypes::route('/'),
            'create' => CreateDeductionType::route('/create'),
            'edit' => EditDeductionType::route('/{record}/edit'),
        ];
    }
}
