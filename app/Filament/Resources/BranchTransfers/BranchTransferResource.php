<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchTransfers;

use App\Actions\Employee\ApproveBranchTransferAction;
use App\Enums\TransferStatus;
use App\Filament\Resources\BranchTransfers\Pages\ListBranchTransfers;
use App\Models\BranchTransfer;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class BranchTransferResource extends Resource
{
    protected static ?string $model = BranchTransfer::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 2;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.branch_transfer.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.branch_transfer.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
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
        $query = parent::getEloquentQuery();

        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null && $user->isStateWideUser()) {
            $query->withoutGlobalScope('branch');
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.branch_transfer.fields.employee'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('fromBranch.code')
                    ->label(__('hrppn.resources.branch_transfer.fields.from_branch'))
                    ->badge()
                    ->color('gray'),

                TextColumn::make('toBranch.code')
                    ->label(__('hrppn.resources.branch_transfer.fields.to_branch'))
                    ->badge()
                    ->color('primary'),

                TextColumn::make('effective_date')
                    ->label(__('hrppn.resources.branch_transfer.fields.effective_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.branch_transfer.fields.status'))
                    ->badge()
                    ->color(fn (TransferStatus $state): string => $state->color()),

                TextColumn::make('requester.name')
                    ->label(__('hrppn.resources.branch_transfer.fields.requested_by'))
                    ->placeholder('-'),

                TextColumn::make('approver.name')
                    ->label(__('hrppn.resources.branch_transfer.fields.approved_by'))
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.branch_transfer.fields.status'))
                    ->options(TransferStatus::options()),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('hrppn.resources.branch_transfer.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(function (BranchTransfer $record): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return $record->status === TransferStatus::Pending
                            && $user !== null
                            && $user->can('approve', $record);
                    })
                    ->form([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.branch_transfer.fields.decision_notes'))
                            ->rows(2),
                    ])
                    ->action(function (BranchTransfer $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();

                        app(ApproveBranchTransferAction::class)->approve(
                            $record,
                            $actor,
                            is_string($data['decision_notes'] ?? null) ? $data['decision_notes'] : null,
                        );
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.branch_transfer.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(function (BranchTransfer $record): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return $record->status === TransferStatus::Pending
                            && $user !== null
                            && $user->can('approve', $record);
                    })
                    ->form([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.branch_transfer.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (BranchTransfer $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();

                        app(ApproveBranchTransferAction::class)->reject(
                            $record,
                            $actor,
                            is_string($data['decision_notes'] ?? null) ? $data['decision_notes'] : null,
                        );
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchTransfers::route('/'),
        ];
    }
}
