<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Models\AllowanceType;
use App\Models\EmployeeAllowance;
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
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AllowancesRelationManager extends RelationManager
{
    protected static string $relationship = 'allowances';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.allowances.title');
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
                Select::make('allowance_type_id')
                    ->label(__('hrppn.relations.allowances.allowance_type'))
                    ->relationship(
                        'allowanceType',
                        'name_ms',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true),
                    )
                    ->getOptionLabelFromRecordUsing(fn (AllowanceType $record): string => $record->localized_name)
                    ->required()
                    ->searchable()
                    ->preload(),

                TextInput::make('amount_rm')
                    ->label(__('hrppn.relations.allowances.amount_rm'))
                    ->numeric()
                    ->minValue(0)
                    ->default('0.00')
                    ->prefix('RM'),

                DatePicker::make('effective_from')
                    ->label(__('hrppn.relations.allowances.effective_from'))
                    ->required()
                    ->default(now()->startOfMonth()->toDateString()),

                DatePicker::make('effective_to')
                    ->label(__('hrppn.relations.allowances.effective_to')),

                Toggle::make('is_active')
                    ->label(__('hrppn.relations.allowances.is_active'))
                    ->default(true),

                Textarea::make('notes')
                    ->label(__('hrppn.relations.allowances.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('allowanceType.localized_name')
                    ->label(__('hrppn.relations.allowances.allowance_type')),

                TextColumn::make('value_display')
                    ->label(__('hrppn.relations.allowances.value'))
                    ->state(fn (EmployeeAllowance $record): string => $record->amount_sen > 0
                        ? MoneyHelper::formatCents($record->amount_sen)
                        : ($record->allowanceType->calculation_type->value === 'percent_of_basic'
                            ? number_format($record->allowanceType->default_percent_bps / 100, 2).'%'
                            : MoneyHelper::formatCents($record->allowanceType->default_amount_sen)))
                    ->badge()
                    ->color('primary'),

                TextColumn::make('effective_from')
                    ->label(__('hrppn.relations.allowances.effective_from'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),

                TextColumn::make('effective_to')
                    ->label(__('hrppn.relations.allowances.effective_to'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->placeholder('-'),

                IconColumn::make('is_active')
                    ->label(__('hrppn.relations.allowances.is_active'))
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => $this->transformAllowanceData($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['amount_rm'] = MoneyHelper::toRinggitString((int) ($data['amount_sen'] ?? 0));

                        return $data;
                    })
                    ->mutateDataUsing(fn (array $data): array => $this->transformAllowanceData($data)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function transformAllowanceData(array $data): array
    {
        /** @var Employment $owner */
        $owner = $this->getOwnerRecord();
        $data['branch_id'] = $owner->branch_id;
        $data['amount_sen'] = MoneyHelper::toCents($data['amount_rm'] ?? 0);

        unset($data['amount_rm']);

        return $data;
    }
}
