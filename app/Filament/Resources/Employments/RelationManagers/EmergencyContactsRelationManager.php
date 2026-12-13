<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EmergencyContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'emergencyContacts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.emergency_contacts.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('hrppn.relations.emergency_contacts.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('relationship')
                    ->label(__('hrppn.relations.emergency_contacts.relationship'))
                    ->required()
                    ->maxLength(60),
                TextInput::make('phone')
                    ->label(__('hrppn.relations.emergency_contacts.phone'))
                    ->tel()
                    ->required()
                    ->maxLength(50),
                Toggle::make('is_primary')
                    ->label(__('hrppn.relations.emergency_contacts.is_primary'))
                    ->default(false),
                Textarea::make('address')
                    ->label(__('hrppn.relations.emergency_contacts.address'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('hrppn.relations.emergency_contacts.name')),
                TextColumn::make('relationship')->label(__('hrppn.relations.emergency_contacts.relationship')),
                TextColumn::make('phone')->label(__('hrppn.relations.emergency_contacts.phone')),
                IconColumn::make('is_primary')->label(__('hrppn.relations.emergency_contacts.is_primary'))->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
