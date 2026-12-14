<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveTypes;

use App\Enums\Gender;
use App\Filament\Resources\LeaveTypes\Pages\CreateLeaveType;
use App\Filament\Resources\LeaveTypes\Pages\EditLeaveType;
use App\Filament\Resources\LeaveTypes\Pages\ListLeaveTypes;
use App\Models\LeaveType;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 16;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.leave_type.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.leave_type.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.leave');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.leave_type.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.leave_type.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                            ),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.leave_type.fields.is_active'))
                            ->default(true),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.leave_type.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.leave_type.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('default_days')
                            ->label(__('hrppn.resources.leave_type.fields.default_days'))
                            ->numeric()
                            ->minValue(0)
                            ->default(0),

                        Select::make('gender_restriction')
                            ->label(__('hrppn.resources.leave_type.fields.gender_restriction'))
                            ->options(Gender::options())
                            ->placeholder(__('hrppn.common.all')),

                        Toggle::make('is_paid')
                            ->label(__('hrppn.resources.leave_type.fields.is_paid'))
                            ->default(true),

                        Toggle::make('requires_document')
                            ->label(__('hrppn.resources.leave_type.fields.requires_document'))
                            ->default(false),

                        Toggle::make('allow_half_day')
                            ->label(__('hrppn.resources.leave_type.fields.allow_half_day'))
                            ->default(true),

                        Toggle::make('allow_carry_forward')
                            ->label(__('hrppn.resources.leave_type.fields.allow_carry_forward'))
                            ->default(false),

                        TextInput::make('max_carry_forward_days')
                            ->label(__('hrppn.resources.leave_type.fields.max_carry_forward_days'))
                            ->numeric()
                            ->minValue(0)
                            ->default(0),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('hrppn.resources.leave_type.fields.code'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('localized_name')
                    ->label(__('hrppn.resources.leave_type.fields.name'))
                    ->searchable(['name_ms', 'name_en']),

                TextColumn::make('default_days')
                    ->label(__('hrppn.resources.leave_type.fields.default_days'))
                    ->numeric(1),

                IconColumn::make('is_paid')
                    ->label(__('hrppn.resources.leave_type.fields.is_paid'))
                    ->boolean(),

                IconColumn::make('requires_document')
                    ->label(__('hrppn.resources.leave_type.fields.requires_document'))
                    ->boolean(),

                IconColumn::make('allow_carry_forward')
                    ->label(__('hrppn.resources.leave_type.fields.allow_carry_forward'))
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.leave_type.fields.is_active'))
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
            'index' => ListLeaveTypes::route('/'),
            'create' => CreateLeaveType::route('/create'),
            'edit' => EditLeaveType::route('/{record}/edit'),
        ];
    }
}
