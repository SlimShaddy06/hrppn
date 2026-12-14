<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeavePolicies;

use App\Filament\Resources\LeavePolicies\Pages\CreateLeavePolicy;
use App\Filament\Resources\LeavePolicies\Pages\EditLeavePolicy;
use App\Filament\Resources\LeavePolicies\Pages\ListLeavePolicies;
use App\Models\EmploymentType;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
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
use Illuminate\Database\Eloquent\Builder;

class LeavePolicyResource extends Resource
{
    protected static ?string $model = LeavePolicy::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?int $navigationSort = 17;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.leave_policy.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.leave_policy.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.leave');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.leave_policy.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('leave_type_id')
                            ->label(__('hrppn.resources.leave_policy.fields.leave_type'))
                            ->relationship(
                                'leaveType',
                                'name_ms',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true),
                            )
                            ->getOptionLabelFromRecordUsing(fn (LeaveType $record): string => $record->localized_name)
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('employment_type_id')
                            ->label(__('hrppn.resources.leave_policy.fields.employment_type'))
                            ->relationship('employmentType', 'name_ms')
                            ->getOptionLabelFromRecordUsing(fn (EmploymentType $record): string => $record->localized_name)
                            ->searchable()
                            ->preload(),

                        TextInput::make('min_service_years')
                            ->label(__('hrppn.resources.leave_policy.fields.min_service_years'))
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),

                        TextInput::make('max_service_years')
                            ->label(__('hrppn.resources.leave_policy.fields.max_service_years'))
                            ->numeric()
                            ->minValue(0),

                        TextInput::make('annual_days')
                            ->label(__('hrppn.resources.leave_policy.fields.annual_days'))
                            ->numeric()
                            ->minValue(0)
                            ->required(),

                        Toggle::make('prorate_new_joiner')
                            ->label(__('hrppn.resources.leave_policy.fields.prorate_new_joiner'))
                            ->default(true),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.leave_policy.fields.is_active'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('leaveType.localized_name')
                    ->label(__('hrppn.resources.leave_policy.fields.leave_type'))
                    ->sortable(),

                TextColumn::make('employmentType.localized_name')
                    ->label(__('hrppn.resources.leave_policy.fields.employment_type'))
                    ->placeholder(__('hrppn.common.all')),

                TextColumn::make('min_service_years')
                    ->label(__('hrppn.resources.leave_policy.fields.min_service_years')),

                TextColumn::make('max_service_years')
                    ->label(__('hrppn.resources.leave_policy.fields.max_service_years'))
                    ->placeholder('∞'),

                TextColumn::make('annual_days')
                    ->label(__('hrppn.resources.leave_policy.fields.annual_days'))
                    ->badge()
                    ->color('primary'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.resources.leave_policy.fields.is_active'))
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
            'index' => ListLeavePolicies::route('/'),
            'create' => CreateLeavePolicy::route('/create'),
            'edit' => EditLeavePolicy::route('/{record}/edit'),
        ];
    }
}
