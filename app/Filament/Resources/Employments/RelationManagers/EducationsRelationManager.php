<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EducationsRelationManager extends RelationManager
{
    protected static string $relationship = 'educations';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.educations.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('level')
                    ->label(__('hrppn.relations.educations.level'))
                    ->required()
                    ->maxLength(60),
                TextInput::make('institution')
                    ->label(__('hrppn.relations.educations.institution'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('field_of_study')
                    ->label(__('hrppn.relations.educations.field_of_study'))
                    ->maxLength(255),
                TextInput::make('year_completed')
                    ->label(__('hrppn.relations.educations.year_completed'))
                    ->numeric()
                    ->minValue(1950)
                    ->maxValue(2100),
                TextInput::make('grade_or_cgpa')
                    ->label(__('hrppn.relations.educations.grade_or_cgpa'))
                    ->maxLength(40),
                TextInput::make('certificate_name')
                    ->label(__('hrppn.relations.educations.certificate_name'))
                    ->maxLength(255),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('level')->label(__('hrppn.relations.educations.level')),
                TextColumn::make('institution')->label(__('hrppn.relations.educations.institution')),
                TextColumn::make('field_of_study')->label(__('hrppn.relations.educations.field_of_study'))->placeholder('-'),
                TextColumn::make('year_completed')->label(__('hrppn.relations.educations.year_completed'))->placeholder('-'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
