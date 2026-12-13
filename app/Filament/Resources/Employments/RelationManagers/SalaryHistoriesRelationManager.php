<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\SalaryChangeReason;
use App\Support\MoneyHelper;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SalaryHistoriesRelationManager extends RelationManager
{
    protected static string $relationship = 'salaryHistories';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.salary_histories.title');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_date', 'desc')
            ->columns([
                TextColumn::make('effective_date')
                    ->label(__('hrppn.relations.salary_histories.effective_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),
                TextColumn::make('old_amount_sen')
                    ->label(__('hrppn.relations.salary_histories.old_amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),
                TextColumn::make('new_amount_sen')
                    ->label(__('hrppn.relations.salary_histories.new_amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('success'),
                TextColumn::make('reason')
                    ->label(__('hrppn.relations.salary_histories.reason'))
                    ->formatStateUsing(fn (SalaryChangeReason $state): string => $state->getLabel()),
                TextColumn::make('notes')
                    ->label(__('hrppn.relations.salary_histories.notes'))
                    ->placeholder('-')
                    ->limit(50),
            ]);
    }
}
