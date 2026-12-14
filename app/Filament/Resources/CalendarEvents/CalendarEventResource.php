<?php

declare(strict_types=1);

namespace App\Filament\Resources\CalendarEvents;

use App\Enums\SystemRole;
use App\Filament\Resources\CalendarEvents\Pages\CreateCalendarEvent;
use App\Filament\Resources\CalendarEvents\Pages\EditCalendarEvent;
use App\Filament\Resources\CalendarEvents\Pages\ListCalendarEvents;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Support\BranchContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CalendarEventResource extends Resource
{
    protected static ?string $model = CalendarEvent::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 19;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.calendar_event.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.calendar_event.plural');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && ($user->isStateWideUser() || $user->hasRole([
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]));
    }

    /**
     * @return Builder<CalendarEvent>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user !== null && ($user->isStateWideUser() || $user->hasAnyBranchRole([SystemRole::HrPpn->value])) && app(BranchContext::class)->branch()?->code === 'PPN') {
            return CalendarEvent::query();
        }

        return CalendarEvent::query()->forBranch(app(BranchContext::class)->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.calendar_event.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label(__('hrppn.resources.calendar_event.fields.title'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        DatePicker::make('event_date')
                            ->label(__('hrppn.resources.calendar_event.fields.event_date'))
                            ->required()
                            ->default(now()->toDateString()),

                        DatePicker::make('end_date')
                            ->label(__('hrppn.resources.calendar_event.fields.end_date'))
                            ->afterOrEqual('event_date'),

                        Select::make('color')
                            ->label(__('hrppn.resources.calendar_event.fields.color'))
                            ->options([
                                'cobalt' => __('hrppn.resources.calendar_event.colors.cobalt'),
                                'teal' => __('hrppn.resources.calendar_event.colors.teal'),
                                'accent' => __('hrppn.resources.calendar_event.colors.accent'),
                                'navy' => __('hrppn.resources.calendar_event.colors.navy'),
                            ])
                            ->default('cobalt')
                            ->required(),

                        Toggle::make('is_global')
                            ->label(__('hrppn.resources.calendar_event.fields.is_global'))
                            ->default(false)
                            ->visible(function (): bool {
                                /** @var User|null $authUser */
                                $authUser = Auth::user();

                                return $authUser !== null && ($authUser->isStateWideUser() || $authUser->hasAnyBranchRole([SystemRole::HrPpn->value]));
                            })
                            ->dehydrated(true)
                            ->formatStateUsing(fn (?CalendarEvent $record): bool => $record !== null && $record->branch_id === null),

                        Textarea::make('description')
                            ->label(__('hrppn.resources.calendar_event.fields.description'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('event_date', 'desc')
            ->columns([
                TextColumn::make('event_date')
                    ->label(__('hrppn.resources.calendar_event.fields.event_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label(__('hrppn.resources.calendar_event.fields.end_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->placeholder('-'),

                TextColumn::make('title')
                    ->label(__('hrppn.resources.calendar_event.fields.title'))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('scope_display')
                    ->label(__('hrppn.resources.calendar_event.fields.scope'))
                    ->state(fn (CalendarEvent $record): string => $record->branch !== null
                        ? $record->branch->code
                        : __('hrppn.resources.calendar_event.fields.scope_global'))
                    ->badge()
                    ->color(fn (CalendarEvent $record): string => $record->branch_id === null ? 'info' : 'primary'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCalendarEvents::route('/'),
            'create' => CreateCalendarEvent::route('/create'),
            'edit' => EditCalendarEvent::route('/{record}/edit'),
        ];
    }
}
