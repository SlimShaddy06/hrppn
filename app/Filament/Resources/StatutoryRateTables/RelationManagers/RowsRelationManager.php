<?php

declare(strict_types=1);

namespace App\Filament\Resources\StatutoryRateTables\RelationManagers;

use App\Support\MoneyHelper;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class RowsRelationManager extends RelationManager
{
    protected static string $relationship = 'rows';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.resources.statutory_rate_table.fields.rows_count');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('wage_min_sen', 'asc')
            ->columns([
                TextColumn::make('wage_min_sen')
                    ->label('Min (RM)')
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state)),
                TextColumn::make('wage_max_sen')
                    ->label('Max (RM)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? MoneyHelper::formatCents($state) : '∞'),
                TextColumn::make('employee_rate_bps')
                    ->label('Employee (%)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? number_format($state / 100, 2).'%' : '-'),
                TextColumn::make('employer_rate_bps')
                    ->label('Employer (%)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? number_format($state / 100, 2).'%' : '-'),
                TextColumn::make('employee_fixed_sen')
                    ->label('Employee (RM)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? MoneyHelper::formatCents($state) : '-'),
                TextColumn::make('employer_fixed_sen')
                    ->label('Employer (RM)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? MoneyHelper::formatCents($state) : '-'),
                TextColumn::make('age_min')
                    ->label('Age Min')
                    ->placeholder('-'),
                TextColumn::make('age_max')
                    ->label('Age Max')
                    ->placeholder('-'),
            ]);
    }
}
