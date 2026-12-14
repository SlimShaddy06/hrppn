<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Models\DeductionType;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Support\MoneyHelper;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeductionsRelationManager extends RelationManager
{
    protected static string $relationship = 'deductions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.deductions.title');
    }

    public function isReadOnly(): bool
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Employment && $owner->is_archived;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('deduction_type_id')
                    ->label(__('hrppn.relations.deductions.deduction_type'))
                    ->relationship(
                        'deductionType',
                        'name_ms',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true),
                    )
                    ->getOptionLabelFromRecordUsing(fn (DeductionType $record): string => $record->localized_name)
                    ->required()
                    ->searchable()
                    ->preload(),

                TextInput::make('amount_rm')
                    ->label(__('hrppn.relations.deductions.amount_rm'))
                    ->numeric()
                    ->minValue(0)
                    ->default('0.00')
                    ->prefix('RM'),

                DatePicker::make('effective_from')
                    ->label(__('hrppn.relations.deductions.effective_from'))
                    ->required()
                    ->default(now()->startOfMonth()->toDateString()),

                DatePicker::make('effective_to')
                    ->label(__('hrppn.relations.deductions.effective_to')),

                Toggle::make('is_loan')
                    ->label(__('hrppn.relations.deductions.is_loan'))
                    ->default(false)
                    ->live(),

                TextInput::make('total_loan_rm')
                    ->label(__('hrppn.relations.deductions.total_loan_rm'))
                    ->numeric()
                    ->minValue(0)
                    ->default('0.00')
                    ->prefix('RM')
                    ->visible(fn (Get $get): bool => (bool) $get('is_loan')),

                TextInput::make('remaining_balance_rm')
                    ->label(__('hrppn.relations.deductions.remaining_balance_rm'))
                    ->numeric()
                    ->minValue(0)
                    ->prefix('RM')
                    ->helperText(__('hrppn.relations.deductions.remaining_balance_hint'))
                    ->visible(fn (Get $get): bool => (bool) $get('is_loan')),

                Toggle::make('is_active')
                    ->label(__('hrppn.relations.deductions.is_active'))
                    ->default(true),

                Textarea::make('notes')
                    ->label(__('hrppn.relations.deductions.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('deductionType.localized_name')
                    ->label(__('hrppn.relations.deductions.deduction_type')),

                TextColumn::make('value_display')
                    ->label(__('hrppn.relations.deductions.value'))
                    ->state(fn (EmployeeDeduction $record): string => $record->amount_sen > 0
                        ? MoneyHelper::formatCents($record->amount_sen)
                        : ($record->deductionType->calculation_type->value === 'percent_of_basic'
                            ? number_format($record->deductionType->default_percent_bps / 100, 2).'%'
                            : MoneyHelper::formatCents($record->deductionType->default_amount_sen)))
                    ->badge()
                    ->color('warning'),

                TextColumn::make('effective_from')
                    ->label(__('hrppn.relations.deductions.effective_from'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),

                TextColumn::make('effective_to')
                    ->label(__('hrppn.relations.deductions.effective_to'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->placeholder('-'),

                IconColumn::make('is_loan')
                    ->label(__('hrppn.relations.deductions.is_loan'))
                    ->boolean(),

                TextColumn::make('remaining_balance_sen')
                    ->label(__('hrppn.relations.deductions.remaining_balance'))
                    ->formatStateUsing(fn (int $state, EmployeeDeduction $record): string => $record->is_loan
                        ? MoneyHelper::formatCents($state)
                        : '-')
                    ->badge()
                    ->color(fn (EmployeeDeduction $record): string => $record->is_loan && $record->remaining_balance_sen === 0 ? 'success' : 'gray'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.relations.deductions.is_active'))
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => $this->transformDeductionData($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['amount_rm'] = MoneyHelper::toRinggitString((int) ($data['amount_sen'] ?? 0));
                        $data['total_loan_rm'] = MoneyHelper::toRinggitString((int) ($data['total_loan_sen'] ?? 0));
                        $data['remaining_balance_rm'] = MoneyHelper::toRinggitString((int) ($data['remaining_balance_sen'] ?? 0));

                        return $data;
                    })
                    ->mutateDataUsing(fn (array $data): array => $this->transformDeductionData($data)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function transformDeductionData(array $data): array
    {
        /** @var Employment $owner */
        $owner = $this->getOwnerRecord();
        $data['branch_id'] = $owner->branch_id;
        $data['amount_sen'] = MoneyHelper::toCents($data['amount_rm'] ?? 0);
        $isLoan = (bool) ($data['is_loan'] ?? false);
        $totalLoanSen = $isLoan ? MoneyHelper::toCents($data['total_loan_rm'] ?? 0) : 0;
        $remainingRaw = $data['remaining_balance_rm'] ?? null;
        $remainingSen = $isLoan
            ? ($remainingRaw !== null && $remainingRaw !== '' ? MoneyHelper::toCents($remainingRaw) : $totalLoanSen)
            : 0;

        $data['total_loan_sen'] = $totalLoanSen;
        $data['remaining_balance_sen'] = $remainingSen;

        unset($data['amount_rm'], $data['total_loan_rm'], $data['remaining_balance_rm']);

        return $data;
    }
}
