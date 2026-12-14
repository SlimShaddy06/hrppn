<?php

declare(strict_types=1);

namespace App\Filament\Resources\ClaimTypes;

use App\Enums\SystemRole;
use App\Filament\Resources\ClaimTypes\Pages\CreateClaimType;
use App\Filament\Resources\ClaimTypes\Pages\EditClaimType;
use App\Filament\Resources\ClaimTypes\Pages\ListClaimTypes;
use App\Models\ClaimType;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class ClaimTypeResource extends Resource
{
    protected static ?string $model = ClaimType::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 28;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.claim_type.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.claim_type.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return parent::canViewAny()
            && $user !== null
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.claim_type.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.claim_type.fields.code'))
                            ->required()
                            ->maxLength(30)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                            ),

                        TextInput::make('annual_limit_rm')
                            ->label(__('hrppn.resources.claim_type.fields.annual_limit_rm'))
                            ->numeric()
                            ->minValue(0)
                            ->default('0.00')
                            ->prefix('RM')
                            ->helperText(__('hrppn.resources.claim_type.helpers.annual_limit')),

                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.claim_type.fields.name_ms'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.claim_type.fields.name_en'))
                            ->required()
                            ->maxLength(255),

                        Toggle::make('is_mileage')
                            ->label(__('hrppn.resources.claim_type.fields.is_mileage'))
                            ->default(false)
                            ->live(),

                        Toggle::make('requires_receipt')
                            ->label(__('hrppn.resources.claim_type.fields.requires_receipt'))
                            ->default(true),

                        Toggle::make('is_active')
                            ->label(__('hrppn.resources.claim_type.fields.is_active'))
                            ->default(true),

                        Repeater::make('mileage_tiers')
                            ->label(__('hrppn.resources.claim_type.fields.mileage_tiers'))
                            ->columns(2)
                            ->visible(fn (Get $get): bool => (bool) $get('is_mileage'))
                            ->schema([
                                TextInput::make('up_to_km')
                                    ->label(__('hrppn.resources.claim_type.fields.up_to_km'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->placeholder(__('hrppn.resources.claim_type.fields.unlimited')),
                                TextInput::make('rate_sen')
                                    ->label(__('hrppn.resources.claim_type.fields.rate_sen'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->required(),
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('hrppn.resources.claim_type.fields.code'))->badge(),
                TextColumn::make('localized_name')->label(__('hrppn.resources.claim_type.fields.name'))->searchable(['name_ms', 'name_en']),
                IconColumn::make('is_mileage')->label(__('hrppn.resources.claim_type.fields.is_mileage'))->boolean(),
                TextColumn::make('annual_limit_sen')
                    ->label(__('hrppn.resources.claim_type.fields.annual_limit_rm'))
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? MoneyHelper::formatCents($state) : __('hrppn.common.none')),
                IconColumn::make('requires_receipt')->label(__('hrppn.resources.claim_type.fields.requires_receipt'))->boolean(),
                IconColumn::make('is_active')->label(__('hrppn.resources.claim_type.fields.is_active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClaimTypes::route('/'),
            'create' => CreateClaimType::route('/create'),
            'edit' => EditClaimType::route('/{record}/edit'),
        ];
    }
}
