<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ExperiencesRelationManager extends RelationManager
{
    protected static string $relationship = 'experiences';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.experiences.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('employer_name')
                    ->label(__('hrppn.relations.experiences.employer_name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('position_title')
                    ->label(__('hrppn.relations.experiences.position_title'))
                    ->required()
                    ->maxLength(255),
                DatePicker::make('start_date')
                    ->label(__('hrppn.relations.experiences.start_date'))
                    ->displayFormat('d/m/Y'),
                DatePicker::make('end_date')
                    ->label(__('hrppn.relations.experiences.end_date'))
                    ->displayFormat('d/m/Y'),
                Textarea::make('responsibilities')
                    ->label(__('hrppn.relations.experiences.responsibilities'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employer_name')->label(__('hrppn.relations.experiences.employer_name')),
                TextColumn::make('position_title')->label(__('hrppn.relations.experiences.position_title')),
                TextColumn::make('start_date')->label(__('hrppn.relations.experiences.start_date'))->date('d/m/Y')->placeholder('-'),
                TextColumn::make('end_date')->label(__('hrppn.relations.experiences.end_date'))->date('d/m/Y')->placeholder('-'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
