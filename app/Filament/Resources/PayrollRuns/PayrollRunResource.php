<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\ProrateMethod;
use App\Filament\Resources\PayrollRuns\Pages\CreatePayrollRun;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\PayrollAdjustmentsRelationManager;
use App\Filament\Resources\PayrollRuns\RelationManagers\PayrollItemsRelationManager;
use App\Models\Department;
use App\Models\Employment;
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
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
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

    protected static bool $shouldRegisterNavigation = false;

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

    /**
     * @return list<Component>
     */
    public static function getRunOptionsSchema(): array
    {
        return [
            Toggle::make('include_overtime')
                ->label(__('hrppn.resources.payroll_run.fields.include_overtime'))
                ->default(true),
            Toggle::make('include_claims')
                ->label(__('hrppn.resources.payroll_run.fields.include_claims'))
                ->default(true),
            Toggle::make('include_unpaid_leave')
                ->label(__('hrppn.resources.payroll_run.fields.include_unpaid_leave'))
                ->default(true),
            Toggle::make('include_recurring_deductions')
                ->label(__('hrppn.resources.payroll_run.fields.include_recurring_deductions'))
                ->default(true),
            Select::make('prorate_method_override')
                ->label(__('hrppn.resources.payroll_run.fields.prorate_method_override'))
                ->options(ProrateMethod::options())
                ->placeholder(__('hrppn.resources.payroll_run.fields.prorate_default_branch'))
                ->nullable(),
            Select::make('selected_department_ids')
                ->label(__('hrppn.resources.payroll_run.fields.selected_departments'))
                ->options(fn (): array => Department::query()
                    ->where('is_active', true)
                    ->orderBy('name_ms')
                    ->get()
                    ->mapWithKeys(fn (Department $d): array => [$d->getKey() => $d->localized_name])
                    ->all())
                ->multiple()
                ->searchable()
                ->preload()
                ->placeholder(__('hrppn.common.all'))
                ->helperText(__('hrppn.resources.payroll_run.helpers.selected_departments')),
            Select::make('excluded_employment_ids')
                ->label(__('hrppn.resources.payroll_run.fields.excluded_employments'))
                ->options(fn (): array => Employment::query()
                    ->with('employee')
                    ->where('is_archived', false)
                    ->where('status', EmploymentStatus::Active->value)
                    ->orderBy('staff_no')
                    ->get()
                    ->mapWithKeys(fn (Employment $e): array => [$e->getKey() => "{$e->staff_no} — {$e->employee->full_name}"])
                    ->all())
                ->multiple()
                ->searchable()
                ->preload()
                ->placeholder(__('hrppn.common.none'))
                ->helperText(__('hrppn.resources.payroll_run.helpers.excluded_employments'))
                ->columnSpanFull(),
        ];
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
                            ->label(__('hrppn.resources.payroll_run.fields.pay_date'))
                            ->default($now->endOfMonth()->toDateString())
                            ->required(),

                        Textarea::make('notes')
                            ->label(__('hrppn.resources.payroll_run.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make(__('hrppn.resources.payroll_run.sections.processing_options'))
                    ->description(__('hrppn.resources.payroll_run.sections.processing_options_desc'))
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (string $operation): bool => $operation === 'view')
                    ->schema(static::getRunOptionsSchema()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['adjustments', 'overrides', 'loanOverrides']))
            ->columns([
                TextColumn::make('period_label')
                    ->label(__('hrppn.resources.payroll_run.fields.period'))
                    ->state(fn (PayrollRun $record): string => $record->period_label)
                    ->description(fn (PayrollRun $record): string => __('hrppn.resources.payroll_run.fields.pay_date').': '.$record->pay_date->format(config('hrppn.formatting.date', 'd/m/Y')))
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

                TextColumn::make('special_items')
                    ->label(__('hrppn.resources.payroll_run.fields.special_items'))
                    ->state(function (PayrollRun $record): string {
                        $adj = (int) ($record->adjustments_count ?? 0);
                        $ov = (int) ($record->overrides_count ?? 0) + (int) ($record->loan_overrides_count ?? 0);
                        if ($adj === 0 && $ov === 0) {
                            return '-';
                        }
                        $parts = [];
                        if ($adj > 0) {
                            $parts[] = "{$adj} ".__('hrppn.resources.payroll_run.badges.adj_short');
                        }
                        if ($ov > 0) {
                            $parts[] = "{$ov} ".__('hrppn.resources.payroll_run.badges.override_short');
                        }

                        return implode(' • ', $parts);
                    })
                    ->badge()
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'info')
                    ->toggleable(),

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
