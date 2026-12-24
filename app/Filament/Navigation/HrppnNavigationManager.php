<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use App\Filament\Pages\ApplyTimeOff;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LeaveCalendar;
use App\Filament\Pages\MyAttendance;
use App\Filament\Pages\MyProfile;
use App\Filament\Pages\MyRecord;
use App\Filament\Pages\MyTp1;
use App\Filament\Pages\SupervisorApprovals;
use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use App\Filament\Resources\MyPayslips\MyPayslipResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use Illuminate\Support\Facades\Auth;

class HrppnNavigationManager extends NavigationManager
{
    /**
     * @return array<NavigationGroup>
     */
    public function get(): array
    {
        $groups = parent::get();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user instanceof User || Filament::getTenant() === null || ! $user->canSwitchAccountViewMode()) {
            return $groups;
        }

        $isPersonalMode = $user->isInPersonalViewMode();
        $dashboardPath = $this->normalizePath(Dashboard::getUrl());
        $leaveCalendarPath = $this->normalizePath(LeaveCalendar::getUrl());

        $personalPaths = array_filter([
            $this->normalizePath(MyProfile::getUrl()),
            $this->normalizePath(MyRecord::getUrl()),
            $this->normalizePath(MyAttendance::getUrl()),
            $this->normalizePath(MyOvertimeResource::getUrl('index')),
            $this->normalizePath(MyPayslipResource::getUrl('index')),
            $this->normalizePath(MyTp1::getUrl()),
            $this->normalizePath(MyLeaveResource::getUrl('index')),
            $this->normalizePath(MyLeaveResource::getUrl('create')),
            $this->normalizePath(MyClaimResource::getUrl('index')),
            $this->normalizePath(MyClaimResource::getUrl('create')),
            $this->normalizePath(ApplyTimeOff::getUrl()),
            $this->normalizePath(SupervisorApprovals::getUrl()),
        ]);

        $filteredGroups = [];

        foreach ($groups as $group) {
            $items = collect($group->getItems())
                ->filter(function (NavigationItem $item) use ($isPersonalMode, $dashboardPath, $leaveCalendarPath, $personalPaths): bool {
                    $key = $item->getKey();
                    $parentKey = $item->getParentItem() ?? '';
                    $path = $this->normalizePath($item->getUrl());

                    if ($path === $dashboardPath || $path === $leaveCalendarPath) {
                        return true;
                    }

                    $isPersonalItem = str_starts_with($key, 'apply_')
                        || str_starts_with($parentKey, 'apply_')
                        || ($path !== null && in_array($path, $personalPaths, true));

                    return $isPersonalMode ? $isPersonalItem : ! $isPersonalItem;
                })
                ->values()
                ->all();

            if ($items === []) {
                continue;
            }

            $clonedGroup = clone $group;
            $clonedGroup->items($items);
            $filteredGroups[] = $clonedGroup;
        }

        return $filteredGroups;
    }

    private function normalizePath(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        return rtrim($path, '/') ?: '/';
    }
}
