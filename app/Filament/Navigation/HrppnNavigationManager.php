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
use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use App\Filament\Resources\MyPayslips\MyPayslipResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use Illuminate\Support\Facades\Auth;

class HrppnNavigationManager extends NavigationManager
{
    public function mountNavigation(): void
    {
        parent::mountNavigation();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user instanceof User || Filament::getTenant() === null || ! $user->canSwitchAccountViewMode()) {
            return;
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
            $this->normalizePath(ApplyTimeOff::getUrl()),
            $this->normalizePath(SupervisorApprovals::getUrl()),
        ]);

        $this->navigationItems = array_values(array_filter(
            $this->navigationItems,
            function (NavigationItem $item) use ($isPersonalMode, $dashboardPath, $leaveCalendarPath, $personalPaths): bool {
                $key = $item->getKey();
                $path = $this->normalizePath($item->getUrl());

                if ($path === $dashboardPath || $path === $leaveCalendarPath) {
                    return true;
                }

                $isPersonalItem = str_starts_with($key, 'apply_')
                    || ($path !== null && in_array($path, $personalPaths, true));

                return $isPersonalMode ? $isPersonalItem : ! $isPersonalItem;
            },
        ));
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
