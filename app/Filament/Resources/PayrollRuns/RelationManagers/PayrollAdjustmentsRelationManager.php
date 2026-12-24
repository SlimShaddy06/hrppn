<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollStatus;
use App\Models\Employment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\MoneyHelper;
use App\Support\PayrollAdjustmentPresets;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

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

    #[On('payroll-run-updated')]
    public function refreshAdjustments(): void
    {
        $this->resetTable();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('preset')
                    ->label(__('hrppn.resources.payroll_run.fields.preset'))
                    ->options(PayrollAdjustmentPresets::options())
                    ->placeholder(__('hrppn.resources.payroll_run.fields.preset_custom'))
                    ->dehydrated(false)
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
                    })
                    ->columnSpanFull(),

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
                    ->required()
                    ->live(),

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
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.relations.payroll_items.staff_no'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('employment.employee.full_name')
                    ->label(__('hrppn.relations.payroll_items.employee_name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('hrppn.relations.payroll_adjustments.type'))
                    ->badge()
                    ->color(fn (PayrollLineType $state): string => $state === PayrollLineType::Earning ? 'success' : 'danger'),
                TextColumn::make('code')
                    ->label(__('hrppn.relations.payroll_adjustments.code'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('label_ms')
                    ->label(__('hrppn.relations.payroll_adjustments.label_ms'))
                    ->description(fn (PayrollAdjustment $record): ?string => $record->notes),
                TextColumn::make('statutory')
                    ->label(__('hrppn.relations.payroll_adjustments.statutory'))
                    ->state(function (PayrollAdjustment $record): string {
                        if ($record->type === PayrollLineType::Deduction) {
                            return '-';
                        }
                        $flags = [];
                        if ($record->is_epf_applicable) {
                            $flags[] = 'KWSP';
                        }
                        if ($record->is_socso_applicable) {
                            $flags[] = 'PERKESO';
                        }
                        if ($record->is_eis_applicable) {
                            $flags[] = 'SIP';
                        }
                        if ($record->is_pcb_applicable) {
                            $flags[] = 'PCB';
                        }

                        return $flags !== [] ? implode(', ', $flags) : __('hrppn.common.none');
                    }),
                TextColumn::make('amount_sen')
                    ->label(__('hrppn.relations.payroll_adjustments.amount_rm'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color(fn (PayrollAdjustment $record): string => $record->type === PayrollLineType::Earning ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('hrppn.relations.payroll_adjustments.type'))
                    ->options([
                        PayrollLineType::Earning->value => PayrollLineType::Earning->getLabel(),
                        PayrollLineType::Deduction->value => PayrollLineType::Deduction->getLabel(),
                    ]),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => $this->transformAdjustmentData($data))
                    ->after(function (PayrollAdjustment $record): void {
                        $this->recomputeEmployeeIfComputed($record->employment_id);
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['amount_rm'] = MoneyHelper::toRinggitString((int) ($data['amount_sen'] ?? 0));

                        return $data;
                    })
                    ->mutateDataUsing(fn (array $data): array => $this->transformAdjustmentData($data))
                    ->after(function (PayrollAdjustment $record): void {
                        $this->recomputeEmployeeIfComputed($record->employment_id);
                    }),
                DeleteAction::make()
                    ->after(function (PayrollAdjustment $record): void {
                        $this->recomputeEmployeeIfComputed($record->employment_id);
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->after(function (): void {
                            $owner = $this->getOwnerRecord();
                            if ($owner instanceof PayrollRun && $owner->status !== PayrollStatus::Draft && ! $owner->isLocked()) {
                                app(PayrollRunnerService::class)->compute($owner, Auth::id() ? (int) Auth::id() : null);
                                $this->dispatch('payroll-run-updated');
                            }
                        }),
                ]),
            ]);
    }

    protected function recomputeEmployeeIfComputed(int $employmentId): void
    {
        $owner = $this->getOwnerRecord();
        if (! $owner instanceof PayrollRun || $owner->isLocked() || $owner->status === PayrollStatus::Draft) {
            return;
        }

        app(PayrollRunnerService::class)->computeSingleEmployee($owner, $employmentId, Auth::id() ? (int) Auth::id() : null);
        $this->dispatch('payroll-run-updated');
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
        if (($data['type'] ?? null) === PayrollLineType::Deduction->value) {
            $data['is_epf_applicable'] = false;
            $data['is_socso_applicable'] = false;
            $data['is_eis_applicable'] = false;
            $data['is_pcb_applicable'] = false;
        }
        unset($data['amount_rm'], $data['preset']);

        return $data;
    }
}
