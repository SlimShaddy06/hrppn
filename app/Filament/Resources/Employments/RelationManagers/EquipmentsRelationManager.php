<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Models\Employment;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EquipmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'equipments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.equipments.title');
    }

    public function isReadOnly(): bool
    {
        $owner = $this->getOwnerRecord();

        return parent::isReadOnly() || ($owner instanceof Employment && $owner->is_archived);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('asset_code')
                    ->label(__('hrppn.relations.equipments.asset_code'))
                    ->maxLength(60),
                TextInput::make('name')
                    ->label(__('hrppn.relations.equipments.name'))
                    ->required()
                    ->maxLength(255),
                Select::make('category')
                    ->label(__('hrppn.relations.equipments.category'))
                    ->options(EquipmentCategory::options())
                    ->default(EquipmentCategory::Laptop->value)
                    ->required(),
                TextInput::make('brand_model')
                    ->label(__('hrppn.relations.equipments.brand_model'))
                    ->maxLength(255),
                TextInput::make('serial_no')
                    ->label(__('hrppn.relations.equipments.serial_no'))
                    ->maxLength(120),
                Select::make('status')
                    ->label(__('hrppn.relations.equipments.status'))
                    ->options(EquipmentStatus::options())
                    ->default(EquipmentStatus::Assigned->value)
                    ->required(),
                DatePicker::make('assigned_at')
                    ->label(__('hrppn.relations.equipments.assigned_at'))
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->required(),
                DatePicker::make('returned_at')
                    ->label(__('hrppn.relations.equipments.returned_at'))
                    ->displayFormat('d/m/Y'),
                Select::make('condition_on_issue')
                    ->label(__('hrppn.relations.equipments.condition_on_issue'))
                    ->options(EquipmentCondition::options())
                    ->default(EquipmentCondition::Good->value)
                    ->required(),
                Select::make('condition_on_return')
                    ->label(__('hrppn.relations.equipments.condition_on_return'))
                    ->options(EquipmentCondition::options()),
                Textarea::make('notes')
                    ->label(__('hrppn.relations.equipments.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('assigned_at', 'desc')
            ->columns([
                TextColumn::make('asset_code')
                    ->label(__('hrppn.relations.equipments.asset_code'))
                    ->badge()
                    ->color('gray')
                    ->placeholder('-'),
                TextColumn::make('name')
                    ->label(__('hrppn.relations.equipments.name'))
                    ->searchable(),
                TextColumn::make('category')
                    ->label(__('hrppn.relations.equipments.category'))
                    ->badge()
                    ->color('primary'),
                TextColumn::make('serial_no')
                    ->label(__('hrppn.relations.equipments.serial_no'))
                    ->placeholder('-'),
                TextColumn::make('assigned_at')
                    ->label(__('hrppn.relations.equipments.assigned_at'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),
                TextColumn::make('status')
                    ->label(__('hrppn.relations.equipments.status'))
                    ->badge()
                    ->color(fn (EquipmentStatus $state): string => $state->color()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(function (array $data): array {
                        /** @var Employment $owner */
                        $owner = $this->getOwnerRecord();
                        $data['branch_id'] = $owner->branch_id;
                        $data['employee_id'] = $owner->employee_id;

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
