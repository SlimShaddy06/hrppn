<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Enums\EmploymentStatus;
use App\Enums\LoanOverrideAction;
use App\Enums\PayrollLineType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryChangeReason;
use App\Exports\PayrollAdjustmentsTemplateExport;
use App\Filament\Pages\PayrollReviewGrid;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Imports\PayrollAdjustmentsImport;
use App\Jobs\SendPayslipEmailJob;
use App\Models\DeductionType;
use App\Models\Department;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunLoanOverride;
use App\Models\User;
use App\Services\Payroll\PayrollBulkIncrementService;
use App\Services\Payroll\PayrollPreflightService;
use App\Services\Payroll\PayrollRunnerService;
use App\Services\Payroll\PayrollVarianceService;
use App\Support\MoneyHelper;
use App\Support\PayrollAdjustmentPresets;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    public function getTitle(): string
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        return __('hrppn.resources.payroll_run.label').' — '.$run->period_label;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                SchemaView::make('filament.resources.payroll-runs.partials.overview'),
                $this->hasInfolist()
                    ? $this->getInfolistContentComponent()
                    : $this->getFormContentComponent(),
                $this->getRelationManagersContentComponent(),
            ]);
    }

    /**
     * @return array<string, int>
     */
    public function getPreflightSummary(): array
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        return app(PayrollPreflightService::class)->inspect($run);
    }

    /**
     * @return array<string, int>|null
     */
    public function getVarianceDeltaSummary(): ?array
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        if ($run->status === PayrollStatus::Draft) {
            return null;
        }

        $comparison = app(PayrollVarianceService::class)->compareWithPrevious($run);

        if ($comparison['previous_run'] === null) {
            return null;
        }

        return $comparison['summary'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open_review_grid')
                ->label(__('hrppn.payroll_review.nav_label'))
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->url(fn (): string => PayrollReviewGrid::getUrl(['run' => $this->record->getKey()]))
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status !== PayrollStatus::Draft),

            Action::make('compute')
                ->label(fn (): string => $this->record instanceof PayrollRun && $this->record->status !== PayrollStatus::Draft
                    ? __('hrppn.resources.payroll_run.actions.recompute')
                    : __('hrppn.resources.payroll_run.actions.compute'))
                ->icon('heroicon-o-calculator')
                ->color('info')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && ! $this->record->isLocked()
                    && Gate::allows('compute', $this->record))
                ->action(function (): void {
                    /** @var PayrollRun $run */
                    $run = $this->record;
                    app(PayrollRunnerService::class)->dispatchBatch($run, Auth::id() ? (int) Auth::id() : null);
                    $this->refreshRunView();

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.computed_notice'))
                        ->success()
                        ->send();
                }),

            ActionGroup::make([
                Action::make('bulk_adjustment')
                    ->label(__('hrppn.resources.payroll_run.actions.bulk_adjustment'))
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->modalHeading(__('hrppn.resources.payroll_run.actions.bulk_adjustment'))
                    ->modalDescription(__('hrppn.resources.payroll_run.actions.bulk_adjustment_desc'))
                    ->modalWidth('3xl')
                    ->form([
                        Select::make('preset')
                            ->label(__('hrppn.resources.payroll_run.fields.preset'))
                            ->options(PayrollAdjustmentPresets::options())
                            ->placeholder(__('hrppn.resources.payroll_run.fields.preset_custom'))
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                $preset = PayrollAdjustmentPresets::get($state);
                                if ($preset === null) {
                                    return;
                                }
                                $set('type', $preset['type']->value);
                                $set('code', $preset['code']);
                                $set('label_ms', $preset['label_ms']);
                                $set('label_en', $preset['label_en']);
                                $set('is_epf_applicable', $preset['is_epf_applicable']);
                                $set('is_socso_applicable', $preset['is_socso_applicable']);
                                $set('is_eis_applicable', $preset['is_eis_applicable']);
                                $set('is_pcb_applicable', $preset['is_pcb_applicable']);
                            }),

                        Select::make('target_scope')
                            ->label(__('hrppn.resources.payroll_run.fields.target_scope'))
                            ->options([
                                'all' => __('hrppn.resources.payroll_run.target_scopes.all'),
                                'department' => __('hrppn.resources.payroll_run.target_scopes.department'),
                                'selected' => __('hrppn.resources.payroll_run.target_scopes.selected'),
                            ])
                            ->default('all')
                            ->required()
                            ->live(),

                        Select::make('department_ids')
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
                            ->required(fn (Get $get): bool => $get('target_scope') === 'department')
                            ->visible(fn (Get $get): bool => $get('target_scope') === 'department'),

                        Select::make('employment_ids')
                            ->label(__('hrppn.relations.payroll_adjustments.employee'))
                            ->options(fn (): array => $this->activeEmploymentOptions())
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->required(fn (Get $get): bool => $get('target_scope') === 'selected')
                            ->visible(fn (Get $get): bool => $get('target_scope') === 'selected'),

                        Select::make('type')
                            ->label(__('hrppn.relations.payroll_adjustments.type'))
                            ->options([
                                PayrollLineType::Earning->value => PayrollLineType::Earning->getLabel(),
                                PayrollLineType::Deduction->value => PayrollLineType::Deduction->getLabel(),
                            ])
                            ->default(PayrollLineType::Earning->value)
                            ->required()
                            ->live(),

                        Select::make('amount_mode')
                            ->label(__('hrppn.resources.payroll_run.fields.amount_mode'))
                            ->options([
                                'fixed_rm' => __('hrppn.enums.calculation_type.fixed'),
                                'percent' => __('hrppn.enums.calculation_type.percent_of_basic'),
                            ])
                            ->default('fixed_rm')
                            ->required()
                            ->live(),

                        TextInput::make('amount_value')
                            ->label(fn (Get $get): string => $get('amount_mode') === 'percent'
                                ? __('hrppn.resources.payroll_run.fields.percent_value')
                                : __('hrppn.relations.payroll_adjustments.amount_rm'))
                            ->numeric()
                            ->minValue(0.01)
                            ->prefix(fn (Get $get): ?string => $get('amount_mode') === 'percent' ? null : 'RM')
                            ->suffix(fn (Get $get): ?string => $get('amount_mode') === 'percent' ? '%' : null)
                            ->required(),

                        TextInput::make('code')
                            ->label(__('hrppn.relations.payroll_adjustments.code'))
                            ->maxLength(30)
                            ->default('BONUS')
                            ->required(),

                        TextInput::make('label_ms')
                            ->label(__('hrppn.relations.payroll_adjustments.label_ms'))
                            ->required(),

                        TextInput::make('label_en')
                            ->label(__('hrppn.relations.payroll_adjustments.label_en'))
                            ->required(),

                        Toggle::make('is_epf_applicable')
                            ->label(__('hrppn.resources.allowance_type.fields.epf'))
                            ->default(true)
                            ->visible(fn (Get $get): bool => $get('type') === PayrollLineType::Earning->value),
                        Toggle::make('is_socso_applicable')
                            ->label(__('hrppn.resources.allowance_type.fields.socso'))
                            ->default(true)
                            ->visible(fn (Get $get): bool => $get('type') === PayrollLineType::Earning->value),
                        Toggle::make('is_eis_applicable')
                            ->label(__('hrppn.resources.allowance_type.fields.eis'))
                            ->default(true)
                            ->visible(fn (Get $get): bool => $get('type') === PayrollLineType::Earning->value),
                        Toggle::make('is_pcb_applicable')
                            ->label(__('hrppn.resources.allowance_type.fields.pcb'))
                            ->default(true)
                            ->visible(fn (Get $get): bool => $get('type') === PayrollLineType::Earning->value),

                        Textarea::make('notes')
                            ->label(__('hrppn.relations.payroll_adjustments.notes'))
                            ->rows(2)
                            ->columnSpanFull(),

                        Toggle::make('auto_recompute')
                            ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                            ->default(true)
                            ->columnSpanFull(),
                    ])
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $scope = (string) ($data['target_scope'] ?? 'all');

                        $query = Employment::query()
                            ->where('branch_id', $run->branch_id)
                            ->where('is_archived', false)
                            ->where('status', EmploymentStatus::Active->value);

                        if ($scope === 'department') {
                            $deptIds = array_map('intval', $data['department_ids'] ?? []);
                            $query->whereIn('department_id', $deptIds);
                        } elseif ($scope === 'selected') {
                            $empIds = array_map('intval', $data['employment_ids'] ?? []);
                            $query->whereIn('id', $empIds);
                        }

                        $employments = $query->get();
                        $isEarning = ($data['type'] ?? PayrollLineType::Earning->value) === PayrollLineType::Earning->value;
                        $mode = (string) ($data['amount_mode'] ?? 'fixed_rm');
                        $rawValue = (float) ($data['amount_value'] ?? 0);
                        $created = 0;

                        foreach ($employments as $emp) {
                            $amountSen = $mode === 'percent'
                                ? (int) round(($emp->current_basic_salary_sen * ($rawValue * 100)) / 10000)
                                : MoneyHelper::toCents($rawValue);

                            if ($amountSen <= 0) {
                                continue;
                            }

                            PayrollAdjustment::query()->create([
                                'branch_id' => $run->branch_id,
                                'payroll_run_id' => $run->getKey(),
                                'employment_id' => $emp->getKey(),
                                'type' => $isEarning ? PayrollLineType::Earning : PayrollLineType::Deduction,
                                'code' => strtoupper(trim((string) $data['code'])),
                                'label_ms' => trim((string) $data['label_ms']),
                                'label_en' => trim((string) $data['label_en']),
                                'amount_sen' => $amountSen,
                                'is_epf_applicable' => $isEarning && (bool) ($data['is_epf_applicable'] ?? false),
                                'is_socso_applicable' => $isEarning && (bool) ($data['is_socso_applicable'] ?? false),
                                'is_eis_applicable' => $isEarning && (bool) ($data['is_eis_applicable'] ?? false),
                                'is_pcb_applicable' => $isEarning && (bool) ($data['is_pcb_applicable'] ?? false),
                                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                            ]);
                            $created++;
                        }

                        if ((bool) ($data['auto_recompute'] ?? false) && $created > 0) {
                            app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.bulk_adjustment_done', ['count' => $created]))
                            ->success()
                            ->send();
                    }),

                Action::make('differential_increments')
                    ->label(__('hrppn.resources.payroll_run.actions.differential_increments'))
                    ->icon('heroicon-o-arrow-trending-up')
                    ->color('success')
                    ->modalHeading(__('hrppn.resources.payroll_run.actions.differential_increments'))
                    ->modalDescription(__('hrppn.resources.payroll_run.actions.differential_increments_desc'))
                    ->modalWidth('5xl')
                    ->form(function (): array {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $defaultEff = CarbonImmutable::create($run->year, $run->month, 1)->toDateString();

                        return [
                            Repeater::make('entries')
                                ->label(__('hrppn.resources.payroll_run.fields.increment_rows'))
                                ->addActionLabel(__('hrppn.resources.payroll_run.actions.add_staff_row'))
                                ->columns(4)
                                ->defaultItems(1)
                                ->schema([
                                    Select::make('employment_id')
                                        ->label(__('hrppn.relations.payroll_adjustments.employee'))
                                        ->options(fn (): array => $this->activeEmploymentOptionsWithSalary())
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->columnSpan(2),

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
                                        ->default($defaultEff)
                                        ->required(),

                                    Toggle::make('generate_arrears')
                                        ->label(__('hrppn.resources.payroll_run.fields.generate_arrears'))
                                        ->helperText(__('hrppn.resources.payroll_run.helpers.generate_arrears'))
                                        ->default(true),

                                    TextInput::make('notes')
                                        ->label(__('hrppn.common.notes'))
                                        ->placeholder(__('hrppn.resources.payroll_run.helpers.increment_notes')),
                                ]),

                            Toggle::make('auto_recompute')
                                ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                                ->default(true),
                        ];
                    })
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        /** @var list<array<string, mixed>> $entries */
                        $entries = array_values($data['entries'] ?? []);

                        $result = app(PayrollBulkIncrementService::class)->apply($entries, $run);

                        if ((bool) ($data['auto_recompute'] ?? false) && $result['updated'] > 0) {
                            app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.differential_increments_done', [
                                'updated' => $result['updated'],
                                'arrears' => $result['arrears_created'],
                                'total' => MoneyHelper::formatCents($result['arrears_total_sen']),
                            ]))
                            ->success()
                            ->send();
                    }),

                Action::make('manage_loans')
                    ->label(__('hrppn.resources.payroll_run.actions.manage_loans'))
                    ->icon('heroicon-o-credit-card')
                    ->color('warning')
                    ->modalHeading(__('hrppn.resources.payroll_run.actions.manage_loans'))
                    ->modalDescription(__('hrppn.resources.payroll_run.actions.manage_loans_desc'))
                    ->modalWidth('5xl')
                    ->fillForm(function (): array {
                        /** @var PayrollRun $run */
                        $run = $this->record;

                        $existing = PayrollRunLoanOverride::query()
                            ->where('payroll_run_id', $run->getKey())
                            ->get()
                            ->map(fn (PayrollRunLoanOverride $ov): array => [
                                'employee_deduction_id' => $ov->employee_deduction_id,
                                'action' => $ov->action->value,
                                'override_amount_rm' => $ov->override_amount_sen !== null
                                    ? MoneyHelper::toRinggitString($ov->override_amount_sen)
                                    : null,
                                'notes' => $ov->notes,
                            ])
                            ->all();

                        return [
                            'loan_overrides' => $existing,
                            'auto_recompute' => true,
                        ];
                    })
                    ->form([
                        Repeater::make('loan_overrides')
                            ->label(__('hrppn.resources.payroll_run.fields.loan_overrides'))
                            ->addActionLabel(__('hrppn.resources.payroll_run.actions.add_loan_override'))
                            ->columns(4)
                            ->schema([
                                Select::make('employee_deduction_id')
                                    ->label(__('hrppn.resources.payroll_run.fields.loan_item'))
                                    ->options(fn (): array => $this->activeDeductionOptions())
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->columnSpan(2),

                                Select::make('action')
                                    ->label(__('hrppn.common.actions'))
                                    ->options(LoanOverrideAction::options())
                                    ->default(LoanOverrideAction::Skip->value)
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

                        Toggle::make('auto_recompute')
                            ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                            ->default(true),
                    ])
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $rows = array_values($data['loan_overrides'] ?? []);
                        $keptIds = [];

                        foreach ($rows as $row) {
                            $deductionId = (int) ($row['employee_deduction_id'] ?? 0);
                            if ($deductionId <= 0) {
                                continue;
                            }
                            $keptIds[] = $deductionId;

                            $action = LoanOverrideAction::tryFrom((string) ($row['action'] ?? 'normal')) ?? LoanOverrideAction::Normal;
                            $overrideSen = $action === LoanOverrideAction::Override
                                ? MoneyHelper::toCents($row['override_amount_rm'] ?? 0)
                                : null;

                            PayrollRunLoanOverride::query()->updateOrCreate(
                                [
                                    'payroll_run_id' => $run->getKey(),
                                    'employee_deduction_id' => $deductionId,
                                ],
                                [
                                    'branch_id' => $run->branch_id,
                                    'action' => $action,
                                    'override_amount_sen' => $overrideSen,
                                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                                ],
                            );
                        }

                        PayrollRunLoanOverride::query()
                            ->where('payroll_run_id', $run->getKey())
                            ->when($keptIds !== [], fn ($q) => $q->whereNotIn('employee_deduction_id', $keptIds))
                            ->when($keptIds === [], fn ($q) => $q)
                            ->delete();

                        if ((bool) ($data['auto_recompute'] ?? false)) {
                            app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.manage_loans_done'))
                            ->success()
                            ->send();
                    }),

                Action::make('add_new_loan')
                    ->label(__('hrppn.resources.payroll_run.actions.add_new_loan'))
                    ->icon('heroicon-o-banknotes')
                    ->color('gray')
                    ->modalHeading(__('hrppn.resources.payroll_run.actions.add_new_loan'))
                    ->form(function (): array {
                        /** @var PayrollRun $run */
                        $run = $this->record;

                        return [
                            Select::make('employment_id')
                                ->label(__('hrppn.relations.payroll_adjustments.employee'))
                                ->options(fn (): array => $this->activeEmploymentOptions())
                                ->searchable()
                                ->preload()
                                ->required(),
                            Select::make('deduction_type_id')
                                ->label(__('hrppn.relations.deductions.deduction_type'))
                                ->options(fn (): array => DeductionType::query()
                                    ->where('is_active', true)
                                    ->orderBy('name_ms')
                                    ->get()
                                    ->mapWithKeys(fn (DeductionType $d): array => [$d->getKey() => $d->localized_name])
                                    ->all())
                                ->searchable()
                                ->preload()
                                ->required(),
                            TextInput::make('amount_rm')
                                ->label(__('hrppn.relations.deductions.amount_rm'))
                                ->numeric()
                                ->minValue(0.01)
                                ->prefix('RM')
                                ->required(),
                            DatePicker::make('effective_from')
                                ->label(__('hrppn.relations.deductions.effective_from'))
                                ->default(CarbonImmutable::create($run->year, $run->month, 1)->toDateString())
                                ->required(),
                            Toggle::make('is_loan')
                                ->label(__('hrppn.relations.deductions.is_loan'))
                                ->default(true)
                                ->live(),
                            TextInput::make('total_loan_rm')
                                ->label(__('hrppn.relations.deductions.total_loan_rm'))
                                ->numeric()
                                ->minValue(0.01)
                                ->prefix('RM')
                                ->visible(fn (Get $get): bool => (bool) $get('is_loan'))
                                ->required(fn (Get $get): bool => (bool) $get('is_loan')),
                            Textarea::make('notes')
                                ->label(__('hrppn.common.notes'))
                                ->rows(2),
                            Toggle::make('auto_recompute')
                                ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                                ->default(true),
                        ];
                    })
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $isLoan = (bool) ($data['is_loan'] ?? false);
                        $totalLoanSen = $isLoan ? MoneyHelper::toCents($data['total_loan_rm'] ?? 0) : 0;

                        EmployeeDeduction::query()->create([
                            'branch_id' => $run->branch_id,
                            'employment_id' => (int) $data['employment_id'],
                            'deduction_type_id' => (int) $data['deduction_type_id'],
                            'amount_sen' => MoneyHelper::toCents($data['amount_rm'] ?? 0),
                            'is_loan' => $isLoan,
                            'total_loan_sen' => $totalLoanSen,
                            'remaining_balance_sen' => $totalLoanSen,
                            'effective_from' => $data['effective_from'],
                            'is_active' => true,
                            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                        ]);

                        if ((bool) ($data['auto_recompute'] ?? false)) {
                            app(PayrollRunnerService::class)->computeSingleEmployee($run, (int) $data['employment_id'], Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.add_new_loan_done'))
                            ->success()
                            ->send();
                    }),

                Action::make('clone_previous_adjustments')
                    ->label(__('hrppn.resources.payroll_run.actions.clone_previous'))
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('hrppn.resources.payroll_run.actions.clone_previous_desc'))
                    ->action(function (): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $copied = app(PayrollRunnerService::class)->cloneAdjustmentsFromPrevious($run);
                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.clone_previous_done', ['count' => $copied]))
                            ->status($copied > 0 ? 'success' : 'warning')
                            ->send();
                    }),

                Action::make('download_adjustment_template')
                    ->label(__('hrppn.resources.payroll_run.actions.download_template'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->action(function (): BinaryFileResponse {
                        /** @var PayrollRun $run */
                        $run = $this->record;

                        return Excel::download(
                            new PayrollAdjustmentsTemplateExport,
                            "templat-pelarasan-gaji-{$run->year}-{$run->month}.xlsx",
                        );
                    }),

                Action::make('import_adjustments_excel')
                    ->label(__('hrppn.resources.payroll_run.actions.import_excel'))
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('info')
                    ->form([
                        FileUpload::make('file')
                            ->label(__('hrppn.resources.employment.actions.import_file'))
                            ->disk('private')
                            ->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv',
                                'application/vnd.ms-excel',
                            ])
                            ->required(),
                        Toggle::make('auto_recompute')
                            ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                            ->default(true),
                    ])
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;
                        $path = Storage::disk('private')->path((string) $data['file']);
                        $import = new PayrollAdjustmentsImport($run);
                        Excel::import($import, $path);
                        Storage::disk('private')->delete((string) $data['file']);

                        if ((bool) ($data['auto_recompute'] ?? false) && ($import->importedAdjustments > 0 || $import->importedOverrides > 0)) {
                            app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        $errorCount = count($import->rowErrors);
                        $body = __('hrppn.resources.payroll_run.actions.import_excel_body', [
                            'adj' => $import->importedAdjustments,
                            'overrides' => $import->importedOverrides,
                            'errors' => $errorCount,
                        ]);

                        if ($errorCount > 0) {
                            $firstErrors = collect($import->rowErrors)->take(3)->pluck('message')->implode(' | ');
                            $body .= "\n".$firstErrors;
                        }

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.import_excel_done'))
                            ->body($body)
                            ->status($errorCount > 0 ? 'warning' : 'success')
                            ->send();
                    }),

                Action::make('edit_run_options')
                    ->label(__('hrppn.resources.payroll_run.actions.edit_options'))
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->color('gray')
                    ->modalHeading(__('hrppn.resources.payroll_run.sections.processing_options'))
                    ->fillForm(function (): array {
                        /** @var PayrollRun $run */
                        $run = $this->record;

                        return [
                            'pay_date' => $run->pay_date->toDateString(),
                            'include_overtime' => $run->include_overtime,
                            'include_claims' => $run->include_claims,
                            'include_unpaid_leave' => $run->include_unpaid_leave,
                            'include_recurring_deductions' => $run->include_recurring_deductions,
                            'prorate_method_override' => $run->prorate_method_override,
                            'selected_department_ids' => $run->selected_department_ids ?? [],
                            'excluded_employment_ids' => $run->excluded_employment_ids ?? [],
                            'notes' => $run->notes,
                            'auto_recompute' => $run->status !== PayrollStatus::Draft,
                        ];
                    })
                    ->form(array_merge(
                        [
                            DatePicker::make('pay_date')
                                ->label(__('hrppn.resources.payroll_run.fields.pay_date'))
                                ->required(),
                        ],
                        PayrollRunResource::getRunOptionsSchema(),
                        [
                            Textarea::make('notes')
                                ->label(__('hrppn.resources.payroll_run.fields.notes'))
                                ->rows(2),
                            Toggle::make('auto_recompute')
                                ->label(__('hrppn.resources.payroll_run.fields.auto_recompute'))
                                ->default(true),
                        ],
                    ))
                    ->action(function (array $data): void {
                        /** @var PayrollRun $run */
                        $run = $this->record;

                        $run->update([
                            'pay_date' => $data['pay_date'],
                            'include_overtime' => (bool) ($data['include_overtime'] ?? true),
                            'include_claims' => (bool) ($data['include_claims'] ?? true),
                            'include_unpaid_leave' => (bool) ($data['include_unpaid_leave'] ?? true),
                            'include_recurring_deductions' => (bool) ($data['include_recurring_deductions'] ?? true),
                            'prorate_method_override' => $data['prorate_method_override'] ?: null,
                            'selected_department_ids' => array_values(array_map('intval', $data['selected_department_ids'] ?? [])) ?: null,
                            'excluded_employment_ids' => array_values(array_map('intval', $data['excluded_employment_ids'] ?? [])) ?: null,
                            'notes' => $data['notes'] ?? null,
                        ]);

                        if ((bool) ($data['auto_recompute'] ?? false)) {
                            app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
                        }

                        $this->refreshRunView();

                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.edit_options_done'))
                            ->success()
                            ->send();
                    }),
            ])
                ->label(__('hrppn.resources.payroll_run.actions.tools_group'))
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('primary')
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && ! $this->record->isLocked()
                    && Gate::allows('compute', $this->record)),

            Action::make('variance_report')
                ->label(__('hrppn.resources.payroll_run.actions.variance_report'))
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status !== PayrollStatus::Draft)
                ->modalHeading(__('hrppn.resources.payroll_run.variance.heading'))
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->modalContent(function (): View {
                    /** @var PayrollRun $run */
                    $run = $this->record;

                    return view('filament.resources.payroll-runs.variance-modal', [
                        'variance' => app(PayrollVarianceService::class)->compareWithPrevious($run),
                    ]);
                }),

            Action::make('approve')
                ->label(__('hrppn.resources.payroll_run.actions.approve'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status === PayrollStatus::Computed
                    && Gate::allows('approve', $this->record))
                ->action(function (): void {
                    /** @var PayrollRun $run */
                    $run = $this->record;
                    /** @var User $user */
                    $user = Auth::user();
                    app(PayrollRunnerService::class)->approve($run, $user);
                    $this->refreshRunView();

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.approved_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('lock')
                ->label(__('hrppn.resources.payroll_run.actions.lock'))
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status === PayrollStatus::Approved
                    && Gate::allows('lock', $this->record))
                ->action(function (): void {
                    /** @var PayrollRun $run */
                    $run = $this->record;
                    app(PayrollRunnerService::class)->lock($run);
                    $this->refreshRunView();

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.locked_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('reopen')
                ->label(__('hrppn.resources.payroll_run.actions.reopen'))
                ->icon('heroicon-o-lock-open')
                ->color('danger')
                ->visible(function (): bool {
                    if (! $this->record instanceof PayrollRun) {
                        return false;
                    }
                    if (! in_array($this->record->status, [PayrollStatus::Approved, PayrollStatus::Locked], true)) {
                        return false;
                    }
                    $user = Auth::user();

                    return $user instanceof User && ($user->isSuperAdmin() || $user->can('Lock:PayrollRun'));
                })
                ->modalHeading(__('hrppn.resources.payroll_run.actions.reopen'))
                ->modalDescription(__('hrppn.resources.payroll_run.actions.reopen_desc'))
                ->form([
                    Textarea::make('unlock_reason')
                        ->label(__('hrppn.resources.payroll_run.fields.unlock_reason'))
                        ->required()
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    /** @var PayrollRun $run */
                    $run = $this->record;
                    /** @var User $user */
                    $user = Auth::user();
                    app(PayrollRunnerService::class)->reopen($run, $user, (string) $data['unlock_reason']);
                    $this->refreshRunView();

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.reopened_notice'))
                        ->warning()
                        ->send();
                }),

            Action::make('email_payslips')
                ->label(__('hrppn.resources.payroll_run.actions.email_payslips'))
                ->icon('heroicon-o-envelope')
                ->color('primary')
                ->requiresConfirmation()
                ->visible(false)
                ->action(function (): void {
                    /** @var PayrollRun $run */
                    $run = $this->record;
                    $jobs = $run->items()
                        ->withoutGlobalScope('branch')
                        ->pluck('id')
                        ->map(fn (int $itemId): SendPayslipEmailJob => new SendPayslipEmailJob($itemId))
                        ->all();

                    if ($jobs !== []) {
                        Bus::batch($jobs)
                            ->name("Payslip Emails {$run->period_label}")
                            ->dispatch();
                    }

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.email_payslips_notice', ['count' => count($jobs)]))
                        ->success()
                        ->send();
                }),

            ActionGroup::make([
                Action::make('bulk_pdf_a4')
                    ->label(__('hrppn.statutory_reports.bulk_payslips_pdf').' (A4)')
                    ->icon('heroicon-o-document-duplicate')
                    ->url(fn (): string => route('payroll.run.payslips-pdf', ['payrollRun' => $this->record, 'paper' => 'a4']))
                    ->openUrlInNewTab(),
                Action::make('bulk_pdf_a5')
                    ->label(__('hrppn.statutory_reports.bulk_payslips_pdf').' (A5)')
                    ->icon('heroicon-o-document-duplicate')
                    ->url(fn (): string => route('payroll.run.payslips-pdf', ['payrollRun' => $this->record, 'paper' => 'a5']))
                    ->openUrlInNewTab(),
                Action::make('bulk_zip')
                    ->label(__('hrppn.statutory_reports.bulk_payslips_zip'))
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->url(fn (): string => route('payroll.run.payslips-zip', ['payrollRun' => $this->record, 'paper' => 'a4', 'protected' => 1])),
                Action::make('payment_list_excel')
                    ->label(__('hrppn.statutory_reports.payment_list_excel'))
                    ->icon('heroicon-o-table-cells')
                    ->url(fn (): string => route('payroll.run.payment-list-excel', ['payrollRun' => $this->record])),
                Action::make('payment_list_pdf')
                    ->label(__('hrppn.statutory_reports.payment_list_pdf'))
                    ->icon('heroicon-o-document-text')
                    ->url(fn (): string => route('payroll.run.payment-list-pdf', ['payrollRun' => $this->record]))
                    ->openUrlInNewTab(),
                Action::make('epf_ecaruman')
                    ->label(__('hrppn.statutory_reports.epf_ecaruman'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (): string => route('payroll.run.epf-ecaruman', ['payrollRun' => $this->record])),
                Action::make('perkeso_assist')
                    ->label(__('hrppn.statutory_reports.perkeso_assist'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (): string => route('payroll.run.perkeso-assist', ['payrollRun' => $this->record])),
                Action::make('lhdn_cp39')
                    ->label(__('hrppn.statutory_reports.lhdn_cp39'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (): string => route('payroll.run.lhdn-cp39', ['payrollRun' => $this->record])),
            ])
                ->label(__('hrppn.resources.payroll_run.actions.exports_group'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status !== PayrollStatus::Draft
                    && PayrollItem::query()->where('payroll_run_id', $this->record->getKey())->exists()),
        ];
    }

    protected function refreshRunView(): void
    {
        $this->record->refresh();
        $this->refreshFormData([
            'status',
            'pay_date',
            'notes',
            'include_overtime',
            'include_claims',
            'include_unpaid_leave',
            'include_recurring_deductions',
            'prorate_method_override',
            'selected_department_ids',
            'excluded_employment_ids',
        ]);
        $this->dispatch('payroll-run-updated');
    }

    /**
     * @return array<int, string>
     */
    protected function activeEmploymentOptions(): array
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        return Employment::query()
            ->with('employee')
            ->where('branch_id', $run->branch_id)
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->orderBy('staff_no')
            ->get()
            ->mapWithKeys(fn (Employment $e): array => [$e->getKey() => "{$e->staff_no} — {$e->employee->full_name}"])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function activeEmploymentOptionsWithSalary(): array
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        return Employment::query()
            ->with('employee')
            ->where('branch_id', $run->branch_id)
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->orderBy('staff_no')
            ->get()
            ->mapWithKeys(fn (Employment $e): array => [
                $e->getKey() => "{$e->staff_no} — {$e->employee->full_name} (".MoneyHelper::formatCents($e->current_basic_salary_sen).')',
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function activeDeductionOptions(): array
    {
        /** @var PayrollRun $run */
        $run = $this->record;

        return EmployeeDeduction::query()
            ->with(['employment.employee', 'deductionType'])
            ->where('branch_id', $run->branch_id)
            ->where('is_active', true)
            ->orderBy('employment_id')
            ->get()
            ->mapWithKeys(function (EmployeeDeduction $d): array {
                $staff = $d->employment->staff_no ?? '#'.$d->employment_id;
                $name = $d->employment->employee->full_name ?? '';
                $type = $d->deductionType->localized_name ?? '-';
                $amt = MoneyHelper::formatCents($d->amount_sen);
                $bal = $d->is_loan
                    ? ' | Baki: '.MoneyHelper::formatCents($d->remaining_balance_sen)
                    : '';

                return [$d->getKey() => "{$staff} {$name} — {$type} ({$amt}/bln{$bal})"];
            })
            ->all();
    }
}
