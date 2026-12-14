<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveEntitlements\Pages;

use App\Enums\EmploymentStatus;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\LeaveEntitlement;
use App\Services\Leave\LeaveEntitlementService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeaveEntitlements extends ListRecords
{
    protected static string $resource = LeaveEntitlementResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $year = (int) now()->year;

        $counts = LeaveEntitlement::query()
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->where('leave_entitlements.year', $year)
            ->selectRaw('leave_types.code as code, count(*) as aggregate')
            ->groupBy('leave_types.code')
            ->pluck('aggregate', 'code');

        $annualCount = (int) ($counts['AL'] ?? 0);
        $medicalCount = (int) ($counts['MC'] ?? 0);
        $otherCount = (int) $counts->except(['AL', 'MC', 'UL'])->sum();
        $allCount = (int) $counts->sum();

        return [
            'annual' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.annual'))
                ->badge($annualCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->where('code', 'AL'))),

            'medical' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.medical'))
                ->badge($medicalCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->where('code', 'MC'))),

            'other' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.other'))
                ->badge($otherCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->whereNotIn('code', ['AL', 'MC', 'UL']))),

            'all' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.all'))
                ->badge($allCount),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('initialize_year')
                ->label(__('hrppn.resources.leave_entitlement.actions.initialize_year'))
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->requiresConfirmation()
                ->action(function (): void {
                    $service = app(LeaveEntitlementService::class);
                    $year = (int) now()->year;
                    $employments = Employment::query()
                        ->where('is_archived', false)
                        ->where('status', EmploymentStatus::Active->value)
                        ->get();

                    foreach ($employments as $employment) {
                        $service->ensureYearEntitlements($employment, $year);
                    }

                    Notification::make()
                        ->title(__('hrppn.resources.leave_entitlement.actions.initialized_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('carry_forward')
                ->label(__('hrppn.resources.leave_entitlement.actions.carry_forward'))
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var Branch|null $branch */
                    $branch = Filament::getTenant();
                    if ($branch === null) {
                        return;
                    }

                    $year = (int) now()->year;
                    $count = app(LeaveEntitlementService::class)->carryForwardYearEnd($branch, $year, $year + 1);

                    Notification::make()
                        ->title(__('hrppn.resources.leave_entitlement.actions.carried_forward_notice', ['count' => $count]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
