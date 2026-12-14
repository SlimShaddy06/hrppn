<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Models\PayrollItem;
use App\Support\MoneyHelper;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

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
                    ->sortable(),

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

                TextColumn::make('total_deductions_sen')
                    ->label(__('hrppn.relations.payroll_items.total_deductions'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),

                TextColumn::make('net_salary_sen')
                    ->label(__('hrppn.relations.payroll_items.net_pay'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('success'),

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
            ->recordActions([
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
            ]);
    }
}
