<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollRuns\Pages\CreatePayrollRun;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\PayrollAdjustmentsRelationManager;
use App\Filament\Resources\PayrollRuns\RelationManagers\PayrollItemsRelationManager;
use App\Models\PayrollRun;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class PayrollRunResource extends Resource
{
    protected static ?string $model = PayrollRun::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 23;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.payroll_run.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.payroll_run.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function form(Schema $schema): Schema
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = CarbonImmutable::createFromDate(2026, $m, 1)
                ->locale(app()->getLocale())
                ->translatedFormat('F');
        }

        return $schema
            ->components([
                Section::make(__('hrppn.resources.payroll_run.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('run_type')
                            ->label(__('hrppn.resources.payroll_run.fields.run_type'))
                            ->options(PayrollRunType::options())
                            ->default(PayrollRunType::Regular->value)
                            ->required()
                            ->disabledOn('edit')
                            ->live(),

                        TextInput::make('year')
                            ->label(__('hrppn.resources.payroll_run.fields.year'))
                            ->numeric()
                            ->minValue(2020)
                            ->maxValue(2050)
                            ->default($now->year)
                            ->required()
                            ->disabledOn('edit'),

                        Select::make('month')
                            ->label(__('hrppn.resources.payroll_run.fields.month'))
                            ->options($months)
                            ->default($now->month)
                            ->required()
                            ->disabledOn('edit')
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, callable $get): Unique => $rule
                                    ->where('branch_id', app(BranchContext::class)->id())
                                    ->where('year', (int) $get('year'))
                                    ->where('run_type', (string) ($get('run_type') ?? PayrollRunType::Regular->value)),
                            ),

                        DatePicker::make('pay_date')
                            ->label(__('hrppn.resources.payroll_run.fields.period'))
                            ->default($now->endOfMonth()->toDateString())
                            ->required(),

                        Textarea::make('notes')
                            ->label(__('hrppn.resources.payroll_run.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('period_label')
                    ->label(__('hrppn.resources.payroll_run.fields.period'))
                    ->state(fn (PayrollRun $record): string => $record->period_label)
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('year', $direction)->orderBy('month', $direction)),

                TextColumn::make('run_type')
                    ->label(__('hrppn.resources.payroll_run.fields.run_type'))
                    ->badge()
                    ->color(fn (PayrollRunType $state): string => $state->getColor()),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.payroll_run.fields.status'))
                    ->badge()
                    ->color(fn (PayrollStatus $state): string => $state->getColor()),

                TextColumn::make('total_employees')
                    ->label(__('hrppn.resources.payroll_run.fields.headcount'))
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_gross_sen')
                    ->label(__('hrppn.resources.payroll_run.fields.total_gross'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('total_deductions_sen')
                    ->label(__('hrppn.resources.payroll_run.fields.total_deductions'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('total_net_sen')
                    ->label(__('hrppn.resources.payroll_run.fields.total_net'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->weight('bold'),

                TextColumn::make('total_employer_contributions_sen')
                    ->label(__('hrppn.resources.payroll_run.fields.total_employer'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('run_type')
                    ->label(__('hrppn.resources.payroll_run.fields.run_type'))
                    ->options(PayrollRunType::options()),
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.payroll_run.fields.status'))
                    ->options(PayrollStatus::options()),
            ])
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make()
                    ->visible(fn (PayrollRun $record): bool => ! $record->isLocked()),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PayrollItemsRelationManager::class,
            PayrollAdjustmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayrollRuns::route('/'),
            'create' => CreatePayrollRun::route('/create'),
            'view' => ViewPayrollRun::route('/{record}'),
        ];
    }
}
