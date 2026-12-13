<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.children.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('hrppn.relations.children.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('ic_or_birth_cert_no')
                    ->label(__('hrppn.relations.children.ic_or_birth_cert_no'))
                    ->maxLength(40),
                DatePicker::make('date_of_birth')
                    ->label(__('hrppn.relations.children.date_of_birth'))
                    ->displayFormat('d/m/Y'),
                Toggle::make('is_studying_tertiary')
                    ->label(__('hrppn.relations.children.is_studying_tertiary'))
                    ->default(false),
                Toggle::make('is_disabled')
                    ->label(__('hrppn.relations.children.is_disabled'))
                    ->default(false),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('hrppn.relations.children.name')),
                TextColumn::make('date_of_birth')->label(__('hrppn.relations.children.date_of_birth'))->date('d/m/Y')->placeholder('-'),
                IconColumn::make('is_studying_tertiary')->label(__('hrppn.relations.children.is_studying_tertiary'))->boolean(),
                IconColumn::make('is_disabled')->label(__('hrppn.relations.children.is_disabled'))->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
