<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollLineType;
use App\Models\Employment;
use App\Models\PayrollRun;
use App\Support\MoneyHelper;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PayrollAdjustmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'adjustments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.payroll_adjustments.title');
    }

    public function isReadOnly(): bool
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof PayrollRun && $owner->isLocked();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('employment_id')
                    ->label(__('hrppn.relations.payroll_adjustments.employee'))
                    ->relationship(
                        'employment',
                        'staff_no',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->with('employee')
                            ->where('is_archived', false)
                            ->whereIn('status', [EmploymentStatus::Active->value, EmploymentStatus::Terminated->value]),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                    ->required()
                    ->searchable()
                    ->preload(),

                Select::make('type')
                    ->label(__('hrppn.relations.payroll_adjustments.type'))
                    ->options([
                        PayrollLineType::Earning->value => PayrollLineType::Earning->getLabel(),
                        PayrollLineType::Deduction->value => PayrollLineType::Deduction->getLabel(),
                    ])
                    ->default(PayrollLineType::Earning->value)
                    ->required(),

                TextInput::make('code')
                    ->label(__('hrppn.relations.payroll_adjustments.code'))
                    ->maxLength(30)
                    ->default('BONUS')
                    ->required(),

                TextInput::make('amount_rm')
                    ->label(__('hrppn.relations.payroll_adjustments.amount_rm'))
                    ->numeric()
                    ->minValue(0.01)
                    ->prefix('RM')
                    ->required(),

                TextInput::make('label_ms')
                    ->label(__('hrppn.relations.payroll_adjustments.label_ms'))
                    ->required(),

                TextInput::make('label_en')
                    ->label(__('hrppn.relations.payroll_adjustments.label_en'))
                    ->required(),

                Toggle::make('is_epf_applicable')
                    ->label(__('hrppn.resources.allowance_type.fields.epf'))
                    ->default(true),
                Toggle::make('is_socso_applicable')
                    ->label(__('hrppn.resources.allowance_type.fields.socso'))
                    ->default(true),
                Toggle::make('is_eis_applicable')
                    ->label(__('hrppn.resources.allowance_type.fields.eis'))
                    ->default(true),
                Toggle::make('is_pcb_applicable')
                    ->label(__('hrppn.resources.allowance_type.fields.pcb'))
                    ->default(true),

                Textarea::make('notes')
                    ->label(__('hrppn.relations.payroll_adjustments.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.relations.payroll_items.staff_no'))
                    ->searchable(),
                TextColumn::make('employment.employee.full_name')
                    ->label(__('hrppn.relations.payroll_items.employee_name'))
                    ->searchable(),
                TextColumn::make('type')
                    ->label(__('hrppn.relations.payroll_adjustments.type'))
                    ->badge()
                    ->color(fn (PayrollLineType $state): string => $state === PayrollLineType::Earning ? 'success' : 'danger'),
                TextColumn::make('label_ms')
                    ->label(__('hrppn.relations.payroll_adjustments.label_ms')),
                TextColumn::make('amount_sen')
                    ->label(__('hrppn.relations.payroll_adjustments.amount_rm'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => $this->transformAdjustmentData($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['amount_rm'] = MoneyHelper::toRinggitString((int) ($data['amount_sen'] ?? 0));

                        return $data;
                    })
                    ->mutateDataUsing(fn (array $data): array => $this->transformAdjustmentData($data)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function transformAdjustmentData(array $data): array
    {
        /** @var PayrollRun $owner */
        $owner = $this->getOwnerRecord();
        $data['branch_id'] = $owner->branch_id;
        $data['amount_sen'] = MoneyHelper::toCents($data['amount_rm'] ?? 0);
        unset($data['amount_rm']);

        return $data;
    }
}
