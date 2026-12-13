<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\ServiceEventType;
use App\Models\Employment;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ServiceEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'serviceEvents';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.service_events.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('event_type')
                    ->label(__('hrppn.relations.service_events.event_type'))
                    ->options(ServiceEventType::options())
                    ->required(),
                DatePicker::make('event_date')
                    ->label(__('hrppn.relations.service_events.event_date'))
                    ->default(now())
                    ->required(),
                DatePicker::make('effective_date')
                    ->label(__('hrppn.relations.service_events.effective_date')),
                TextInput::make('title')
                    ->label(__('hrppn.relations.service_events.title_field'))
                    ->required()
                    ->maxLength(255),
                Textarea::make('description')
                    ->label(__('hrppn.relations.service_events.description'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('event_date', 'desc')
            ->columns([
                TextColumn::make('event_date')
                    ->label(__('hrppn.relations.service_events.event_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),
                TextColumn::make('event_type')
                    ->label(__('hrppn.relations.service_events.event_type'))
                    ->badge()
                    ->color('primary'),
                TextColumn::make('title')
                    ->label(__('hrppn.relations.service_events.title_field'))
                    ->searchable(),
                TextColumn::make('description')
                    ->label(__('hrppn.relations.service_events.description'))
                    ->limit(50)
                    ->placeholder('-'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->visible(function (): bool {
                        $owner = $this->getOwnerRecord();

                        return $owner instanceof Employment && ! $owner->is_archived;
                    })
                    ->mutateDataUsing(function (array $data): array {
                        /** @var Employment $owner */
                        $owner = $this->getOwnerRecord();
                        $data['branch_id'] = $owner->branch_id;
                        $data['employee_id'] = $owner->employee_id;

                        return $data;
                    }),
            ]);
    }
}
