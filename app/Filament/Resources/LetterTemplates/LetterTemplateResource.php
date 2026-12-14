<?php

declare(strict_types=1);

namespace App\Filament\Resources\LetterTemplates;

use App\Enums\SystemRole;
use App\Filament\Resources\LetterTemplates\Pages\CreateLetterTemplate;
use App\Filament\Resources\LetterTemplates\Pages\EditLetterTemplate;
use App\Filament\Resources\LetterTemplates\Pages\ListLetterTemplates;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class LetterTemplateResource extends Resource
{
    protected static ?string $model = LetterTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?int $navigationSort = 9;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.letter_template.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.letter_template.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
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
                Section::make(__('hrppn.resources.letter_template.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label(__('hrppn.resources.letter_template.fields.code'))
                            ->required()
                            ->maxLength(40),
                        Toggle::make('is_active')
                            ->label(__('hrppn.common.active'))
                            ->default(true),
                        TextInput::make('name_ms')
                            ->label(__('hrppn.resources.letter_template.fields.name_ms'))
                            ->required(),
                        TextInput::make('name_en')
                            ->label(__('hrppn.resources.letter_template.fields.name_en'))
                            ->required(),
                        TextInput::make('subject_ms')
                            ->label(__('hrppn.resources.letter_template.fields.subject_ms'))
                            ->required(),
                        TextInput::make('subject_en')
                            ->label(__('hrppn.resources.letter_template.fields.subject_en'))
                            ->required(),
                        Textarea::make('body_ms')
                            ->label(__('hrppn.resources.letter_template.fields.body_ms'))
                            ->helperText(__('hrppn.resources.letter_template.helpers.placeholders'))
                            ->rows(6)
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('body_en')
                            ->label(__('hrppn.resources.letter_template.fields.body_en'))
                            ->rows(6)
                            ->required()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('hrppn.resources.letter_template.fields.code'))->badge(),
                TextColumn::make('localized_name')->label(__('hrppn.resources.letter_template.fields.name'))->searchable(['name_ms', 'name_en']),
                TextColumn::make('branch.code')
                    ->label(__('hrppn.resources.public_holiday.fields.scope'))
                    ->placeholder(__('hrppn.common.global'))
                    ->badge()
                    ->color('info'),
                IconColumn::make('is_active')->label(__('hrppn.common.active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLetterTemplates::route('/'),
            'create' => CreateLetterTemplate::route('/create'),
            'edit' => EditLetterTemplate::route('/{record}/edit'),
        ];
    }

    public static function resolveBranchIdForCreate(): ?int
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null && ($user->isSuperAdmin() || $user->hasRole(SystemRole::HrPpn->value))) {
            return null;
        }

        return app(BranchContext::class)->id();
    }
}
