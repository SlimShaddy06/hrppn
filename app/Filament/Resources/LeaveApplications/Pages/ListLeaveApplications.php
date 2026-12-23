<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveApplications\Pages;

use App\Enums\LeaveStatus;
use App\Filament\Resources\LeaveApplications\LeaveApplicationResource;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Models\LeaveApplication;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeaveApplications extends ListRecords
{
    protected static string $resource = LeaveApplicationResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = LeaveApplication::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pendingCount = (int) ($counts[LeaveStatus::Pending->value] ?? 0);
        $approvedCount = (int) ($counts[LeaveStatus::Approved->value] ?? 0);
        $rejectedCount = (int) ($counts[LeaveStatus::Rejected->value] ?? 0);
        $cancelledCount = (int) ($counts[LeaveStatus::Cancelled->value] ?? 0);
        $allCount = $pendingCount + $approvedCount + $rejectedCount + $cancelledCount;

        return [
            'all' => Tab::make(__('hrppn.resources.leave_application.tabs.all'))
                ->badge($allCount),

            'pending' => Tab::make(__('hrppn.resources.leave_application.tabs.pending'))
                ->badge($pendingCount)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', LeaveStatus::Pending->value)),

            'approved' => Tab::make(__('hrppn.resources.leave_application.tabs.approved'))
                ->badge($approvedCount)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', LeaveStatus::Approved->value)),

            'rejected' => Tab::make(__('hrppn.resources.leave_application.tabs.rejected'))
                ->badge($rejectedCount)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', LeaveStatus::Rejected->value)),

            'cancelled' => Tab::make(__('hrppn.resources.leave_application.tabs.cancelled'))
                ->badge($cancelledCount)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', LeaveStatus::Cancelled->value)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view_balances')
                ->label(__('hrppn.resources.leave_application.actions.view_balances'))
                ->icon('heroicon-o-scale')
                ->color('gray')
                ->visible(fn (): bool => LeaveEntitlementResource::canViewAny())
                ->url(fn (): string => LeaveEntitlementResource::getUrl('index')),

            CreateAction::make(),
        ];
    }
}
