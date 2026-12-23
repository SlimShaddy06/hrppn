<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tp1Declarations;

use App\Enums\SystemRole;
use App\Enums\Tp1Status;
use App\Filament\Resources\Tp1Declarations\Pages\ListTp1Declarations;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Support\MoneyHelper;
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

class Tp1DeclarationResource extends Resource
{
    protected static ?string $model = Tp1Declaration::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static ?int $navigationSort = 24;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.tp1.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.tp1.plural');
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
                    ->label(__('hrppn.resources.tp1.fields.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.tp1.fields.employee'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('year')
                    ->label(__('hrppn.resources.tp1.fields.year'))
                    ->sortable(),

                TextColumn::make('total_relief_sen')
                    ->label(__('hrppn.resources.tp1.fields.total_relief'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('primary'),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.tp1.fields.status'))
                    ->badge()
                    ->color(fn (Tp1Status $state): string => $state->getColor()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.tp1.fields.status'))
                    ->options(Tp1Status::options()),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('hrppn.resources.tp1.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Tp1Declaration $record): bool => Gate::allows('approve', $record))
                    ->action(function (Tp1Declaration $record): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $record->update([
                            'status' => Tp1Status::Approved,
                            'reviewed_by' => $actor->getKey(),
                            'reviewed_at' => now(),
                        ]);

                        Notification::make()
                            ->title(__('hrppn.resources.tp1.actions.approved_notice'))
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.tp1.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Tp1Declaration $record): bool => Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.profile_update_request.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (Tp1Declaration $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $record->update([
                            'status' => Tp1Status::Rejected,
                            'reviewed_by' => $actor->getKey(),
                            'reviewed_at' => now(),
                            'decision_notes' => (string) $data['decision_notes'],
                        ]);

                        Notification::make()
                            ->title(__('hrppn.resources.tp1.actions.rejected_notice'))
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTp1Declarations::route('/'),
        ];
    }
}
