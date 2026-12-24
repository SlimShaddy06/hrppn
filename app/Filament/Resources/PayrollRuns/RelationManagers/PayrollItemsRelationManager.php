<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Enums\LoanOverrideAction;
use App\Enums\SalaryChangeReason;
use App\Models\EmployeeDeduction;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunLoanOverride;
use App\Models\PayrollRunOverride;
use App\Services\Payroll\PayrollBulkIncrementService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\MoneyHelper;
use App\Support\PayrollAdjustmentPresets;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

class PayrollItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.payroll_items.title');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    #[On('payroll-run-updated')]
    public function refreshItems(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('staff_no', 'asc')
            ->columns([
                TextColumn::make('staff_no')
                    ->label(__('hrppn.relations.payroll_items.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee_name')
                    ->label(__('hrppn.relations.payroll_items.employee_name'))
                    ->searchable()
                    ->sortable()
                    ->description(function (PayrollItem $record): ?string {
                        $tags = [];
                        if ($record->prorate_ratio < 1.0) {
                            $tags[] = __('hrppn.relations.payroll_items.badges.prorated');
                        }
                        if ($record->total_deductions_sen >= $record->gross_salary_sen && $record->gross_salary_sen > 0) {
                            $tags[] = __('hrppn.relations.payroll_items.badges.zero_net');
                        }

                        return $tags !== [] ? implode(' • ', $tags) : $record->department_name;
                    }),

                TextColumn::make('basic_salary_sen')
                    ->label(__('hrppn.relations.payroll_items.basic_salary'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('total_allowances_sen')
                    ->label(__('hrppn.relations.payroll_items.allowances'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('overtime_sen')
                    ->label(__('hrppn.relations.payroll_items.overtime'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->toggleable(),

                TextColumn::make('gross_salary_sen')
                    ->label(__('hrppn.relations.payroll_items.gross_pay'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('epf_employee_sen')
                    ->label(__('hrppn.relations.payroll_items.epf_emp'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('socso_employee_sen')
                    ->label(__('hrppn.relations.payroll_items.socso_emp'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->toggleable(),

                TextColumn::make('eis_employee_sen')
                    ->label(__('hrppn.relations.payroll_items.eis_emp'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->toggleable(),

                TextColumn::make('pcb_sen')
                    ->label(__('hrppn.relations.payroll_items.pcb'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('other_deductions_sen')
                    ->label(__('hrppn.relations.payroll_items.other_deductions'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->toggleable(),

                TextColumn::make('total_deductions_sen')
                    ->label(__('hrppn.relations.payroll_items.total_deductions'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('net_salary_sen')
                    ->label(__('hrppn.relations.payroll_items.net_pay'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color(fn (PayrollItem $record): string => $record->net_salary_sen <= 0 ? 'danger' : 'success'),

                IconColumn::make('has_minimum_wage_warning')
                    ->label(__('hrppn.relations.payroll_items.min_wage_warning'))
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-check-circle')
                    ->trueColor('danger')
                    ->falseColor('success'),

                TextColumn::make('employer_total')
                    ->label(__('hrppn.relations.payroll_items.employer_total'))
                    ->state(fn (PayrollItem $record): string => MoneyHelper::formatCents(
                        $record->epf_employer_sen + $record->socso_employer_sen + $record->eis_employer_sen
                    ))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('department_name')
                    ->label(__('hrppn.resources.employment.fields.department'))
                    ->options(function (): array {
                        /** @var PayrollRun $run */
                        $run = $this->getOwnerRecord();

                        return PayrollItem::query()
                            ->where('payroll_run_id', $run->getKey())
                            ->whereNotNull('department_name')
                            ->distinct()
                            ->orderBy('department_name')
                            ->pluck('department_name', 'department_name')
                            ->all();
                    }),
                TernaryFilter::make('has_minimum_wage_warning')
                    ->label(__('hrppn.relations.payroll_items.min_wage_warning')),
                Filter::make('prorated_only')
                    ->label(__('hrppn.relations.payroll_items.filters.prorated_only'))
                    ->query(fn (Builder $query): Builder => $query->where('prorate_ratio', '<', 1.0)),
                Filter::make('zero_net_only')
                    ->label(__('hrppn.relations.payroll_items.filters.zero_net_only'))
                    ->query(fn (Builder $query): Builder => $query->whereRaw('total_deductions_sen >= gross_salary_sen')),
            ])
            ->recordActions([
                Action::make('view_breakdown')
                    ->label(__('hrppn.relations.payroll_items.actions.breakdown'))
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (PayrollItem $record): string => "{$record->staff_no} — {$record->employee_name}")
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (PayrollItem $record): View => view(
                        'filament.resources.payroll-runs.item-breakdown-modal',
                        ['item' => $record->loadMissing('lines')],
                    )),

                ActionGroup::make([
                    Action::make('quick_adjust')
                        ->label(__('hrppn.relations.payroll_items.actions.quick_adjust'))
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->color('primary')
                        ->visible(fn (): bool => $this->canModifyRun())
                        ->modalHeading(fn (PayrollItem $record): string => __('hrppn.relations.payroll_items.actions.quick_adjust').': '.$record->employee_name)
                        ->modalWidth('2xl')
                        ->fillForm(function (PayrollItem $record): array {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();
                            $ov = PayrollRunOverride::query()
                                ->where('payroll_run_id', $run->getKey())
                                ->where('employment_id', $record->employment_id)
                                ->first();

                            return [
                                'is_excluded' => $ov !== null && $ov->is_excluded,
                                'override_basic_salary_rm' => $ov?->override_basic_salary_sen !== null
                                    ? MoneyHelper::toRinggitString($ov->override_basic_salary_sen)
                                    : null,
                                'override_unpaid_leave_days' => $ov?->override_unpaid_leave_days,
                                'override_notes' => $ov?->notes,
                            ];
                        })
                        ->form([
                            Toggle::make('is_excluded')
                                ->label(__('hrppn.relations.payroll_items.fields.exclude_staff'))
                                ->helperText(__('hrppn.relations.payroll_items.helpers.exclude_staff'))
                                ->default(false),
                            TextInput::make('override_basic_salary_rm')
                                ->label(__('hrppn.relations.payroll_items.fields.override_basic_rm'))
                                ->helperText(__('hrppn.relations.payroll_items.helpers.override_basic_rm'))
                                ->numeric()
                                ->minValue(0)
                                ->prefix('RM'),
                            TextInput::make('override_unpaid_leave_days')
                                ->label(__('hrppn.relations.payroll_items.fields.override_unpaid_leave'))
                                ->helperText(__('hrppn.relations.payroll_items.helpers.override_unpaid_leave'))
                                ->numeric()
                                ->minValue(0)
                                ->step(0.5),
                            Textarea::make('override_notes')
                                ->label(__('hrppn.common.notes'))
                                ->rows(2),
                            Select::make('adj_preset')
                                ->label(__('hrppn.relations.payroll_items.fields.optional_adjustment'))
                                ->options(PayrollAdjustmentPresets::options())
                                ->placeholder(__('hrppn.common.none'))
                                ->live()
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    $preset = PayrollAdjustmentPresets::get($state);
                                    if ($preset === null) {
                                        return;
                                    }
                                    $set('adj_amount_rm', null);
                                }),
                            TextInput::make('adj_amount_rm')
                                ->label(__('hrppn.relations.payroll_adjustments.amount_rm'))
                                ->numeric()
                                ->minValue(0.01)
                                ->prefix('RM')
                                ->visible(fn (Get $get): bool => filled($get('adj_preset')))
                                ->required(fn (Get $get): bool => filled($get('adj_preset'))),
                        ])
                        ->action(function (PayrollItem $record, array $data): void {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();

                            $hasOverride = (bool) ($data['is_excluded'] ?? false)
                                || filled($data['override_basic_salary_rm'] ?? null)
                                || filled($data['override_unpaid_leave_days'] ?? null)
                                || filled($data['override_notes'] ?? null);

                            if ($hasOverride) {
                                PayrollRunOverride::query()->updateOrCreate(
                                    [
                                        'payroll_run_id' => $run->getKey(),
                                        'employment_id' => $record->employment_id,
                                    ],
                                    [
                                        'branch_id' => $run->branch_id,
                                        'is_excluded' => (bool) ($data['is_excluded'] ?? false),
                                        'override_basic_salary_sen' => filled($data['override_basic_salary_rm'] ?? null)
                                            ? MoneyHelper::toCents($data['override_basic_salary_rm'])
                                            : null,
                                        'override_unpaid_leave_days' => filled($data['override_unpaid_leave_days'] ?? null)
                                            ? (float) $data['override_unpaid_leave_days']
                                            : null,
                                        'notes' => isset($data['override_notes']) && trim((string) $data['override_notes']) !== ''
                                            ? trim((string) $data['override_notes'])
                                            : null,
                                    ],
                                );
                            } else {
                                PayrollRunOverride::query()
                                    ->where('payroll_run_id', $run->getKey())
                                    ->where('employment_id', $record->employment_id)
                                    ->delete();
                            }

                            $preset = PayrollAdjustmentPresets::get($data['adj_preset'] ?? null);
                            if ($preset !== null && filled($data['adj_amount_rm'] ?? null)) {
                                PayrollAdjustment::query()->create([
                                    'branch_id' => $run->branch_id,
                                    'payroll_run_id' => $run->getKey(),
                                    'employment_id' => $record->employment_id,
                                    'type' => $preset['type'],
                                    'code' => $preset['code'],
                                    'label_ms' => $preset['label_ms'],
                                    'label_en' => $preset['label_en'],
                                    'amount_sen' => MoneyHelper::toCents($data['adj_amount_rm']),
                                    'is_epf_applicable' => $preset['is_epf_applicable'],
                                    'is_socso_applicable' => $preset['is_socso_applicable'],
                                    'is_eis_applicable' => $preset['is_eis_applicable'],
                                    'is_pcb_applicable' => $preset['is_pcb_applicable'],
                                ]);
                            }

                            app(PayrollRunnerService::class)->computeSingleEmployee($run, $record->employment_id, Auth::id() ? (int) Auth::id() : null);
                            $this->dispatch('payroll-run-updated');

                            Notification::make()
                                ->title(__('hrppn.relations.payroll_items.actions.recomputed_staff'))
                                ->success()
                                ->send();
                        }),

                    Action::make('update_salary')
                        ->label(__('hrppn.relations.payroll_items.actions.update_salary'))
                        ->icon('heroicon-o-arrow-trending-up')
                        ->color('success')
                        ->visible(fn (): bool => $this->canModifyRun())
                        ->modalHeading(fn (PayrollItem $record): string => __('hrppn.relations.payroll_items.actions.update_salary').': '.$record->employee_name)
                        ->form(function (PayrollItem $record): array {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();

                            return [
                                Select::make('mode')
                                    ->label(__('hrppn.resources.payroll_run.fields.increment_mode'))
                                    ->options([
                                        'fixed_rm' => __('hrppn.resources.payroll_run.increment_modes.fixed_rm'),
                                        'percent' => __('hrppn.resources.payroll_run.increment_modes.percent'),
                                        'new_salary' => __('hrppn.resources.payroll_run.increment_modes.new_salary'),
                                    ])
                                    ->default('fixed_rm')
                                    ->required()
                                    ->live(),
                                TextInput::make('value')
                                    ->label(fn (Get $get): string => match ($get('mode')) {
                                        'percent' => __('hrppn.resources.payroll_run.fields.percent_value'),
                                        'new_salary' => __('hrppn.resources.payroll_run.fields.new_basic_rm'),
                                        default => __('hrppn.resources.payroll_run.fields.increment_rm'),
                                    })
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->prefix(fn (Get $get): ?string => $get('mode') === 'percent' ? null : 'RM')
                                    ->suffix(fn (Get $get): ?string => $get('mode') === 'percent' ? '%' : null)
                                    ->required(),
                                Select::make('reason')
                                    ->label(__('hrppn.relations.salary_histories.reason'))
                                    ->options(SalaryChangeReason::options())
                                    ->default(SalaryChangeReason::AnnualIncrement->value)
                                    ->required(),
                                DatePicker::make('effective_date')
                                    ->label(__('hrppn.relations.salary_histories.effective_date'))
                                    ->default(CarbonImmutable::create($run->year, $run->month, 1)->toDateString())
                                    ->required(),
                                Toggle::make('generate_arrears')
                                    ->label(__('hrppn.resources.payroll_run.fields.generate_arrears'))
                                    ->default(true),
                                Textarea::make('notes')
                                    ->label(__('hrppn.common.notes'))
                                    ->rows(2),
                            ];
                        })
                        ->action(function (PayrollItem $record, array $data): void {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();

                            app(PayrollBulkIncrementService::class)->apply([
                                [
                                    'employment_id' => $record->employment_id,
                                    'mode' => $data['mode'],
                                    'value' => $data['value'],
                                    'reason' => $data['reason'],
                                    'effective_date' => $data['effective_date'],
                                    'generate_arrears' => (bool) ($data['generate_arrears'] ?? false),
                                    'notes' => $data['notes'] ?? null,
                                ],
                            ], $run);

                            app(PayrollRunnerService::class)->computeSingleEmployee($run, $record->employment_id, Auth::id() ? (int) Auth::id() : null);
                            $this->dispatch('payroll-run-updated');

                            Notification::make()
                                ->title(__('hrppn.relations.payroll_items.actions.salary_updated_notice'))
                                ->success()
                                ->send();
                        }),

                    Action::make('manage_staff_loans')
                        ->label(__('hrppn.relations.payroll_items.actions.manage_loans'))
                        ->icon('heroicon-o-credit-card')
                        ->color('warning')
                        ->visible(fn (PayrollItem $record): bool => $this->canModifyRun()
                            && EmployeeDeduction::query()->where('employment_id', $record->employment_id)->where('is_active', true)->exists())
                        ->modalHeading(fn (PayrollItem $record): string => __('hrppn.relations.payroll_items.actions.manage_loans').': '.$record->employee_name)
                        ->modalWidth('3xl')
                        ->fillForm(function (PayrollItem $record): array {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();
                            $loans = EmployeeDeduction::query()
                                ->with('deductionType')
                                ->where('employment_id', $record->employment_id)
                                ->where('is_active', true)
                                ->get();

                            $existingOverrides = PayrollRunLoanOverride::query()
                                ->where('payroll_run_id', $run->getKey())
                                ->whereIn('employee_deduction_id', $loans->pluck('id'))
                                ->get()
                                ->keyBy('employee_deduction_id');

                            return [
                                'loans' => $loans->map(function (EmployeeDeduction $loan) use ($existingOverrides): array {
                                    $ov = $existingOverrides->get($loan->getKey());

                                    return [
                                        'employee_deduction_id' => $loan->getKey(),
                                        'action' => $ov?->action->value ?? LoanOverrideAction::Normal->value,
                                        'override_amount_rm' => $ov?->override_amount_sen !== null
                                            ? MoneyHelper::toRinggitString($ov->override_amount_sen)
                                            : MoneyHelper::toRinggitString($loan->amount_sen),
                                        'notes' => $ov?->notes,
                                    ];
                                })->values()->all(),
                            ];
                        })
                        ->form(fn (PayrollItem $record): array => [
                            Repeater::make('loans')
                                ->label(__('hrppn.relations.deductions.title'))
                                ->addable(false)
                                ->deletable(false)
                                ->reorderable(false)
                                ->columns(3)
                                ->schema([
                                    Select::make('employee_deduction_id')
                                        ->label(__('hrppn.relations.deductions.deduction_type'))
                                        ->options(fn (): array => EmployeeDeduction::query()
                                            ->with('deductionType')
                                            ->where('employment_id', $record->employment_id)
                                            ->where('is_active', true)
                                            ->get()
                                            ->mapWithKeys(fn (EmployeeDeduction $d): array => [
                                                $d->getKey() => ($d->deductionType->localized_name ?? '-').' ('.MoneyHelper::formatCents($d->amount_sen).'/bln'.($d->is_loan ? ' | Baki '.MoneyHelper::formatCents($d->remaining_balance_sen) : '').')',
                                            ])
                                            ->all())
                                        ->disabled()
                                        ->dehydrated(),

                                    Select::make('action')
                                        ->label(__('hrppn.common.actions'))
                                        ->options(LoanOverrideAction::options())
                                        ->required()
                                        ->live(),

                                    TextInput::make('override_amount_rm')
                                        ->label(__('hrppn.resources.payroll_run.fields.override_amount_rm'))
                                        ->numeric()
                                        ->minValue(0)
                                        ->prefix('RM')
                                        ->visible(fn (Get $get): bool => $get('action') === LoanOverrideAction::Override->value)
                                        ->required(fn (Get $get): bool => $get('action') === LoanOverrideAction::Override->value),

                                    TextInput::make('notes')
                                        ->label(__('hrppn.common.notes'))
                                        ->columnSpanFull(),
                                ]),
                        ])
                        ->action(function (PayrollItem $record, array $data): void {
                            /** @var PayrollRun $run */
                            $run = $this->getOwnerRecord();

                            foreach ($data['loans'] ?? [] as $row) {
                                $dedId = (int) ($row['employee_deduction_id'] ?? 0);
                                if ($dedId <= 0) {
                                    continue;
                                }
                                $action = LoanOverrideAction::tryFrom((string) ($row['action'] ?? 'normal')) ?? LoanOverrideAction::Normal;

                                if ($action === LoanOverrideAction::Normal) {
                                    PayrollRunLoanOverride::query()
                                        ->where('payroll_run_id', $run->getKey())
                                        ->where('employee_deduction_id', $dedId)
                                        ->delete();

                                    continue;
                                }

                                PayrollRunLoanOverride::query()->updateOrCreate(
                                    [
                                        'payroll_run_id' => $run->getKey(),
                                        'employee_deduction_id' => $dedId,
                                    ],
                                    [
                                        'branch_id' => $run->branch_id,
                                        'action' => $action,
                                        'override_amount_sen' => $action === LoanOverrideAction::Override
                                            ? MoneyHelper::toCents($row['override_amount_rm'] ?? 0)
                                            : null,
                                        'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                                    ],
                                );
                            }

                            app(PayrollRunnerService::class)->computeSingleEmployee($run, $record->employment_id, Auth::id() ? (int) Auth::id() : null);
                            $this->dispatch('payroll-run-updated');

                            Notification::make()
                                ->title(__('hrppn.relations.payroll_items.actions.recomputed_staff'))
                                ->success()
                                ->send();
                        }),

                    Action::make('print_payslip')
                        ->label(__('hrppn.relations.payroll_items.print_payslip'))
                        ->icon('heroicon-o-printer')
                        ->url(fn (PayrollItem $record): string => route('payroll.payslip.print', $record))
                        ->openUrlInNewTab(),

                    Action::make('download_pdf')
                        ->label(__('hrppn.resources.my_payslip.actions.download_pdf'))
                        ->icon('heroicon-o-document-arrow-down')
                        ->color('primary')
                        ->url(fn (PayrollItem $record): string => route('payroll.payslip.pdf', ['payrollItem' => $record, 'paper' => 'a4']))
                        ->openUrlInNewTab(),
                ]),
            ]);
    }

    protected function canModifyRun(): bool
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof PayrollRun && ! $owner->isLocked();
    }
}
