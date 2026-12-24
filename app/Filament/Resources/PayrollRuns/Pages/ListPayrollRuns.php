<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPayrollRuns extends ListRecords
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('quick_next_month')
                ->label(__('hrppn.resources.payroll_run.actions.quick_next_month'))
                ->icon('heroicon-o-bolt')
                ->color('success')
                ->visible(fn (): bool => PayrollRunResource::canCreate())
                ->modalHeading(__('hrppn.resources.payroll_run.actions.quick_next_month'))
                ->modalDescription(__('hrppn.resources.payroll_run.actions.quick_next_month_desc'))
                ->form(function (): array {
                    $branchId = app(BranchContext::class)->id();
                    /** @var PayrollRun|null $latest */
                    $latest = PayrollRun::query()
                        ->where('branch_id', $branchId)
                        ->where('run_type', PayrollRunType::Regular->value)
                        ->orderByDesc('year')
                        ->orderByDesc('month')
                        ->first();

                    $nextDate = $latest !== null
                        ? CarbonImmutable::create($latest->year, $latest->month, 1)->addMonth()
                        : CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfMonth();

                    $months = [];
                    for ($m = 1; $m <= 12; $m++) {
                        $months[$m] = CarbonImmutable::createFromDate(2026, $m, 1)
                            ->locale(app()->getLocale())
                            ->translatedFormat('F');
                    }

                    return [
                        TextInput::make('year')
                            ->label(__('hrppn.resources.payroll_run.fields.year'))
                            ->numeric()
                            ->minValue(2020)
                            ->maxValue(2050)
                            ->default($nextDate->year)
                            ->required(),
                        Select::make('month')
                            ->label(__('hrppn.resources.payroll_run.fields.month'))
                            ->options($months)
                            ->default($nextDate->month)
                            ->required(),
                        DatePicker::make('pay_date')
                            ->label(__('hrppn.resources.payroll_run.fields.pay_date'))
                            ->default($nextDate->endOfMonth()->toDateString())
                            ->required(),
                        Toggle::make('copy_previous_adjustments')
                            ->label(__('hrppn.resources.payroll_run.fields.copy_previous_adjustments'))
                            ->default(true),
                        Toggle::make('auto_compute')
                            ->label(__('hrppn.resources.payroll_run.fields.auto_compute_now'))
                            ->default(true),
                    ];
                })
                ->action(function (array $data): void {
                    $branchId = app(BranchContext::class)->id();
                    $year = (int) $data['year'];
                    $month = (int) $data['month'];

                    $exists = PayrollRun::query()
                        ->where('branch_id', $branchId)
                        ->where('year', $year)
                        ->where('month', $month)
                        ->where('run_type', PayrollRunType::Regular->value)
                        ->exists();

                    if ($exists) {
                        Notification::make()
                            ->title(__('hrppn.resources.payroll_run.actions.period_already_exists'))
                            ->warning()
                            ->send();

                        return;
                    }

                    $run = PayrollRun::query()->create([
                        'branch_id' => $branchId,
                        'year' => $year,
                        'month' => $month,
                        'run_type' => PayrollRunType::Regular,
                        'pay_date' => $data['pay_date'],
                        'status' => PayrollStatus::Draft,
                    ]);

                    $runner = app(PayrollRunnerService::class);
                    $copied = 0;

                    if ((bool) ($data['copy_previous_adjustments'] ?? false)) {
                        $copied = $runner->cloneAdjustmentsFromPrevious($run);
                    }

                    if ((bool) ($data['auto_compute'] ?? false)) {
                        $runner->compute($run, auth()->id() ? (int) auth()->id() : null);
                    }

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.quick_next_month_done', [
                            'period' => $run->period_label,
                            'copied' => $copied,
                        ]))
                        ->success()
                        ->send();

                    $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                }),

            CreateAction::make(),
        ];
    }
}
