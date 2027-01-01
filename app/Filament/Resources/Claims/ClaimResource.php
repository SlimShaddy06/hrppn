<?php

declare(strict_types=1);

namespace App\Filament\Resources\Claims;

use App\Enums\ClaimStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\Claims\Pages\ListClaims;
use App\Filament\Resources\Claims\Support\ClaimItemsModalAction;
use App\Models\Claim;
use App\Models\User;
use App\Services\Claim\ClaimService;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ClaimResource extends Resource
{
    protected static ?string $model = Claim::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 22;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.claim.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.claim.plural');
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
        return parent::getEloquentQuery()->with(['employment', 'employee', 'items.claimType']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->groups([
                Group::make('claim_month')
                    ->label(__('hrppn.resources.claim.fields.period'))
                    ->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn (Claim $record): string => sprintf('%04d-%02d', $record->claim_year, $record->claim_month))
                    ->getTitleFromRecordUsing(fn (Claim $record): string => $record->period_label)
                    ->groupQueryUsing(fn (QueryBuilder $query): QueryBuilder => $query->groupBy('claim_year', 'claim_month'))
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('claim_year', $direction)->orderBy('claim_month', $direction))
                    ->scopeQueryUsing(fn (Builder $query, Claim $record): Builder => $query->where('claim_year', $record->claim_year)->where('claim_month', $record->claim_month))
                    ->scopeQueryByKeyUsing(function (Builder $query, ?string $key): Builder {
                        if ($key === null || ! preg_match('/^(\d{4})-(\d{2})$/', $key, $matches)) {
                            return $query;
                        }

                        return $query
                            ->where('claim_year', (int) $matches[1])
                            ->where('claim_month', (int) $matches[2]);
                    })
                    ->collapsible(),
            ])
            ->defaultGroup('claim_month', direction: 'desc')
            ->recordAction('view_items')
            ->columns([
                TextColumn::make('claim_no')
                    ->label(__('hrppn.resources.claim.fields.claim_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('period_label')
                    ->label(__('hrppn.resources.claim.fields.period'))
                    ->state(fn (Claim $record): string => $record->period_label)
                    ->badge()
                    ->color('gray')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('claim_year', $direction)
                        ->orderBy('claim_month', $direction)),

                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.claim.fields.staff_no'))
                    ->searchable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.claim.fields.employee'))
                    ->searchable(),

                TextColumn::make('title')
                    ->label(__('hrppn.resources.claim.fields.title'))
                    ->searchable(),

                TextColumn::make('total_amount_sen')
                    ->label(__('hrppn.resources.claim.fields.total_amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('primary'),

                ClaimItemsModalAction::receiptCountColumn(),

                IconColumn::make('pay_with_payroll')
                    ->label(__('hrppn.resources.claim.fields.pay_with_payroll'))
                    ->boolean(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.claim.fields.status'))
                    ->badge()
                    ->color(fn (ClaimStatus $state): string => $state->getColor()),
            ])
            ->filters([
                SelectFilter::make('claim_month')
                    ->label(__('hrppn.resources.payroll_run.fields.month'))
                    ->options(fn (): array => Claim::monthOptions()),
                SelectFilter::make('claim_year')
                    ->label(__('hrppn.resources.payroll_run.fields.year'))
                    ->options(function (): array {
                        $years = Claim::query()
                            ->distinct()
                            ->orderByDesc('claim_year')
                            ->pluck('claim_year')
                            ->map(fn (mixed $year): int => (int) $year)
                            ->all();

                        $currentYear = (int) now('Asia/Kuala_Lumpur')->year;
                        if (! in_array($currentYear, $years, true)) {
                            array_unshift($years, $currentYear);
                        }

                        rsort($years);

                        return collect($years)
                            ->mapWithKeys(fn (int $year): array => [$year => (string) $year])
                            ->all();
                    }),
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.claim.fields.status'))
                    ->options(ClaimStatus::options()),
            ])
            ->recordActions([
                ClaimItemsModalAction::make(),
                Action::make('approve')
                    ->label(__('hrppn.resources.claim.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Claim $record): bool => $record->status === ClaimStatus::Pending && Gate::allows('approve', $record))
                    ->action(function (Claim $record): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(ClaimService::class)->approve($record, $actor);

                        Notification::make()
                            ->title(__('hrppn.resources.claim.actions.approved_notice'))
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.claim.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Claim $record): bool => $record->status === ClaimStatus::Pending && Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.profile_update_request.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (Claim $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(ClaimService::class)->reject($record, $actor, (string) $data['decision_notes']);

                        Notification::make()
                            ->title(__('hrppn.resources.claim.actions.rejected_notice'))
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClaims::route('/'),
        ];
    }
}
