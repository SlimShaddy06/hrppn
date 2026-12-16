<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProfileUpdateRequests;

use App\Enums\ProfileUpdateStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\ProfileUpdateRequests\Pages\ListProfileUpdateRequests;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ProfileUpdateRequestResource extends Resource
{
    protected static ?string $model = ProfileUpdateRequest::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?int $navigationSort = 22;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.profile_update_request.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.profile_update_request.plural');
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

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employment', 'employee', 'reviewer']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.profile_update_request.fields.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.profile_update_request.fields.employee'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('summary')
                    ->label(__('hrppn.resources.profile_update_request.fields.changes'))
                    ->state(fn (ProfileUpdateRequest $record): string => $record->summary)
                    ->wrap(),

                TextColumn::make('reason')
                    ->label(__('hrppn.resources.profile_update_request.fields.reason'))
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.profile_update_request.fields.status'))
                    ->badge()
                    ->color(fn (ProfileUpdateStatus $state): string => $state->getColor()),

                TextColumn::make('created_at')
                    ->label(__('hrppn.resources.profile_update_request.fields.created_at'))
                    ->dateTime(config('hrppn.formatting.datetime', 'd/m/Y H:i'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.profile_update_request.fields.status'))
                    ->options(ProfileUpdateStatus::options())
                    ->default(ProfileUpdateStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('hrppn.resources.profile_update_request.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (ProfileUpdateRequest $record): bool => Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.profile_update_request.fields.decision_notes'))
                            ->rows(2),
                    ])
                    ->action(function (ProfileUpdateRequest $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(ProfileUpdateRequestService::class)->approve(
                            request: $record,
                            reviewer: $actor,
                            notes: isset($data['decision_notes']) ? (string) $data['decision_notes'] : null,
                        );

                        Notification::make()
                            ->title(__('hrppn.resources.profile_update_request.actions.approved_notice'))
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.profile_update_request.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (ProfileUpdateRequest $record): bool => Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.profile_update_request.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (ProfileUpdateRequest $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(ProfileUpdateRequestService::class)->reject(
                            request: $record,
                            reviewer: $actor,
                            notes: (string) $data['decision_notes'],
                        );

                        Notification::make()
                            ->title(__('hrppn.resources.profile_update_request.actions.rejected_notice'))
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfileUpdateRequests::route('/'),
        ];
    }
}
