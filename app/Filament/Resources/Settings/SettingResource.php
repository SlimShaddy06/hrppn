<?php

declare(strict_types=1);

namespace App\Filament\Resources\Settings;

use App\Filament\Resources\Settings\Pages\CreateSetting;
use App\Filament\Resources\Settings\Pages\EditSetting;
use App\Filament\Resources\Settings\Pages\ListSettings;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SettingResource extends Resource
{
    protected static ?string $model = Setting::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'key';

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.setting.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.setting.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.system');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && User::isCurrentSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.setting.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('group')
                            ->label(__('hrppn.resources.setting.fields.group'))
                            ->required()
                            ->default('general')
                            ->maxLength(50),

                        TextInput::make('key')
                            ->label(__('hrppn.resources.setting.fields.key'))
                            ->required()
                            ->maxLength(100),

                        Select::make('type')
                            ->label(__('hrppn.resources.setting.fields.type'))
                            ->options([
                                'string' => __('hrppn.resources.setting.types.string'),
                                'integer' => __('hrppn.resources.setting.types.integer'),
                                'boolean' => __('hrppn.resources.setting.types.boolean'),
                                'json' => __('hrppn.resources.setting.types.json'),
                            ])
                            ->default('string')
                            ->required(),

                        Toggle::make('is_encrypted')
                            ->label(__('hrppn.resources.setting.fields.is_encrypted'))
                            ->default(false),

                        Textarea::make('value')
                            ->label(__('hrppn.resources.setting.fields.value'))
                            ->rows(2)
                            ->columnSpanFull(),

                        TextInput::make('description_ms')
                            ->label(__('hrppn.resources.setting.fields.description_ms'))
                            ->maxLength(255),

                        TextInput::make('description_en')
                            ->label(__('hrppn.resources.setting.fields.description_en'))
                            ->maxLength(255),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('group')
                    ->label(__('hrppn.resources.setting.fields.group'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('key')
                    ->label(__('hrppn.resources.setting.fields.key'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('value')
                    ->label(__('hrppn.resources.setting.fields.value'))
                    ->formatStateUsing(fn (?string $state, Setting $record): string => $record->is_encrypted ? '••••••••' : ($state ?? '-'))
                    ->limit(50),

                TextColumn::make('type')
                    ->label(__('hrppn.resources.setting.fields.type'))
                    ->badge()
                    ->color('gray'),

                IconColumn::make('is_encrypted')
                    ->label(__('hrppn.resources.setting.fields.is_encrypted'))
                    ->boolean(),

                TextColumn::make('updated_at')
                    ->label(__('hrppn.common.updated_at'))
                    ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('group')
                    ->label(__('hrppn.resources.setting.fields.group'))
                    ->options([
                        'general' => 'general',
                        'security' => 'security',
                        'organization' => 'organization',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSettings::route('/'),
            'create' => CreateSetting::route('/create'),
            'edit' => EditSetting::route('/{record}/edit'),
        ];
    }
}
