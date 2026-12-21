<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\DayOfWeek;
use App\Enums\EmploymentStatus;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class PhaseOneOverviewWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        /** @var Branch|null $branch */
        $branch = Filament::getTenant();
        /** @var User|null $user */
        $user = Auth::user();

        $weekendLabels = collect($branch !== null ? $branch->weekend_days : [])
            ->map(function (string $day): string {
                $enum = DayOfWeek::tryFrom($day);

                return $enum !== null ? $enum->getLabel() : $day;
            })
            ->implode(', ');

        $branchUsersCount = $branch !== null ? $branch->users()->count() : 0;
        $activeStaffCount = Employment::query()
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->count();
        $branchSettingsCount = Setting::query()->count();
        $branchAuditsCount = Activity::query()->count();
        $totalActiveBranches = Branch::query()->where('is_active', true)->count();

        $twoFactorActive = $user?->hasTwoFactorEnabled() ?? false;

        $stats = [
            Stat::make(
                __('hrppn.widgets.overview.active_branch'),
                $branch !== null ? $branch->code : '-',
            )
                ->description($weekendLabels !== '' ? __('hrppn.widgets.overview.weekend_prefix').' '.$weekendLabels : __('hrppn.widgets.overview.total_active_branches', ['count' => $totalActiveBranches]))
                ->color('primary'),

            Stat::make(
                __('hrppn.widgets.overview.active_staff'),
                (string) $activeStaffCount,
            )
                ->description(__('hrppn.widgets.overview.branch_users').': '.$branchUsersCount)
                ->color('success'),

            Stat::make(
                __('hrppn.widgets.overview.branch_settings'),
                (string) $branchSettingsCount,
            )
                ->description(__('hrppn.widgets.overview.recent_audits').': '.$branchAuditsCount)
                ->color('warning'),
        ];

        if (Filament::hasMultiFactorAuthentication()) {
            $stats[] = Stat::make(
                __('hrppn.widgets.overview.two_factor_status'),
                $twoFactorActive ? __('hrppn.widgets.overview.two_factor_active') : __('hrppn.widgets.overview.two_factor_inactive'),
            )
                ->color($twoFactorActive ? 'success' : 'danger');
        }

        return $stats;
    }
}
