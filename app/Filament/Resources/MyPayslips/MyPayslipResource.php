<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyPayslips;

use App\Enums\PayrollStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\MyPayslips\Pages\ListMyPayslips;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class MyPayslipResource extends Resource
{
    protected static ?string $model = PayrollItem::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.my_payslip.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.my_payslip.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.payroll');
    }

    public static function getNavigationSort(): ?int
    {
        return User::personalNavigationSort(2, 5);
    }

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null || ! static::canViewAny()) {
            return false;
        }

        if (! ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return true;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<PayrollItem>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();
        $userId = $user?->getKey() ?? 0;

        return PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'payrollRun'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->whereHas('payrollRun', fn (Builder $query): Builder => $query->whereIn('status', [
                PayrollStatus::Approved->value,
                PayrollStatus::Locked->value,
            ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('payrollRun.period_label')
                    ->label(__('hrppn.resources.my_payslip.fields.period')),

                TextColumn::make('branch.code')
                    ->label(__('hrppn.resources.my_payslip.fields.branch'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('staff_no')
                    ->label(__('hrppn.resources.my_payslip.fields.staff_no')),

                TextColumn::make('basic_salary_sen')
                    ->label(__('hrppn.resources.my_payslip.fields.basic_salary'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('gross_salary_sen')
                    ->label(__('hrppn.resources.my_payslip.fields.gross_pay'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('total_deductions_sen')
                    ->label(__('hrppn.resources.my_payslip.fields.total_deductions'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('net_salary_sen')
                    ->label(__('hrppn.resources.my_payslip.fields.net_pay'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('success'),

                TextColumn::make('payrollRun.status')
                    ->label(__('hrppn.resources.my_payslip.fields.status'))
                    ->badge()
                    ->color(fn (PayrollStatus $state): string => $state->getColor()),
            ])
            ->recordActions([
                Action::make('print_payslip')
                    ->label(__('hrppn.resources.my_payslip.actions.print'))
                    ->icon('heroicon-o-printer')
                    ->url(fn (PayrollItem $record): string => route('payroll.payslip.print', $record))
                    ->openUrlInNewTab(),
                Action::make('download_pdf')
                    ->label(__('hrppn.resources.my_payslip.actions.download_pdf'))
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('primary')
                    ->url(fn (PayrollItem $record): string => route('payroll.payslip.pdf', ['payrollItem' => $record, 'paper' => 'a4']))
                    ->openUrlInNewTab(),
                Action::make('borang_ea')
                    ->label(__('hrppn.resources.my_payslip.actions.borang_ea'))
                    ->icon('heroicon-o-document-check')
                    ->color('success')
                    ->url(fn (PayrollItem $record): string => route('payroll.employment.borang-ea', [
                        'employment' => $record->employment_id,
                        'year' => $record->payrollRun->year,
                    ]))
                    ->openUrlInNewTab(),
                Action::make('salary_confirmation')
                    ->label(__('hrppn.resources.my_payslip.actions.salary_confirmation'))
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->url(fn (PayrollItem $record): string => route('payroll.employment.salary-confirmation', [
                        'employment' => $record->employment_id,
                    ]))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyPayslips::route('/'),
        ];
    }
}
