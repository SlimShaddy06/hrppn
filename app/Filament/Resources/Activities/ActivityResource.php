<?php

declare(strict_types=1);

namespace App\Filament\Resources\Activities;

use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Models\Activity;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.activity.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.activity.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.system');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && User::isCurrentSuperAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.activity.label'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('log_name')
                            ->label(__('hrppn.resources.activity.fields.log_name'))
                            ->badge(),

                        TextEntry::make('event')
                            ->label(__('hrppn.resources.activity.fields.event'))
                            ->badge(),

                        TextEntry::make('description')
                            ->label(__('hrppn.resources.activity.fields.description')),

                        TextEntry::make('created_at')
                            ->label(__('hrppn.resources.activity.fields.created_at'))
                            ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i')),

                        TextEntry::make('causer.name')
                            ->label(__('hrppn.resources.activity.fields.causer'))
                            ->placeholder('-'),

                        TextEntry::make('subject_type')
                            ->label(__('hrppn.resources.activity.fields.subject_type'))
                            ->placeholder('-'),

                        KeyValueEntry::make('properties')
                            ->label(__('hrppn.resources.activity.fields.properties'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('log_name')
                    ->label(__('hrppn.resources.activity.fields.log_name'))
                    ->badge()
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('event')
                    ->label(__('hrppn.resources.activity.fields.event'))
                    ->badge()
                    ->color('warning')
                    ->placeholder('-'),

                TextColumn::make('description')
                    ->label(__('hrppn.resources.activity.fields.description'))
                    ->searchable(),

                TextColumn::make('causer.name')
                    ->label(__('hrppn.resources.activity.fields.causer'))
                    ->placeholder('-')
                    ->searchable(),

                TextColumn::make('subject_type')
                    ->label(__('hrppn.resources.activity.fields.subject_type'))
                    ->formatStateUsing(fn (?string $state): string => $state !== null ? class_basename($state) : '-'),

                TextColumn::make('created_at')
                    ->label(__('hrppn.resources.activity.fields.created_at'))
                    ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('log_name')
                    ->label(__('hrppn.resources.activity.fields.log_name'))
                    ->options([
                        'hrppn' => 'hrppn',
                        'auth' => 'auth',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }
}
