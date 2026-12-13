<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SpousesRelationManager extends RelationManager
{
    protected static string $relationship = 'spouses';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.spouses.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('hrppn.relations.spouses.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('ic_no')
                    ->label(__('hrppn.relations.spouses.ic_no'))
                    ->maxLength(30),
                Toggle::make('is_working')
                    ->label(__('hrppn.relations.spouses.is_working'))
                    ->default(false),
                TextInput::make('employer_name')
                    ->label(__('hrppn.relations.spouses.employer_name'))
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label(__('hrppn.relations.spouses.phone'))
                    ->maxLength(50),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('hrppn.relations.spouses.name')),
                IconColumn::make('is_working')->label(__('hrppn.relations.spouses.is_working'))->boolean(),
                TextColumn::make('employer_name')->label(__('hrppn.relations.spouses.employer_name'))->placeholder('-'),
                TextColumn::make('phone')->label(__('hrppn.relations.spouses.phone'))->placeholder('-'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
