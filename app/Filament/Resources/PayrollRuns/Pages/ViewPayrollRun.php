<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Jobs\SendPayslipEmailJob;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayrollRunnerService;
use App\Services\Payroll\PayrollVarianceService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;

class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('compute')
                ->label(__('hrppn.resources.payroll_run.actions.compute'))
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
                    $this->refreshFormData(['status', 'notes']);

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.computed_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('variance_report')
                ->label(__('hrppn.resources.payroll_run.actions.variance_report'))
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->status !== PayrollStatus::Draft)
                ->modalHeading(__('hrppn.resources.payroll_run.variance.heading'))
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

                    Notification::make()
                        ->title(__('hrppn.resources.payroll_run.actions.locked_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('email_payslips')
                ->label(__('hrppn.resources.payroll_run.actions.email_payslips'))
                ->icon('heroicon-o-envelope')
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof PayrollRun
                    && $this->record->isPublishedToStaff()
                    && Gate::allows('view', $this->record))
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
}
