<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\CalendarEvent;
use App\Models\Claim;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveApplication;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\ProfileUpdateRequest;
use App\Models\PublicHoliday;
use App\Models\ServiceEvent;
use App\Models\Tp1Declaration;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

class HrppnCache
{
    public const int DASHBOARD_TTL_SECONDS = 60;

    public const int REFERENCE_TTL_SECONDS = 300;

    public static function dashboardVersion(?int $branchId): int
    {
        $key = 'hrppn:v:dash:'.($branchId ?? 0);

        return (int) Cache::get($key, 1);
    }

    public static function bumpDashboard(?int $branchId = null): void
    {
        $globalKey = 'hrppn:v:dash:0';
        Cache::put($globalKey, ((int) Cache::get($globalKey, 1)) + 1, now()->addDays(7));

        if ($branchId !== null && $branchId > 0) {
            $branchKey = 'hrppn:v:dash:'.$branchId;
            Cache::put($branchKey, ((int) Cache::get($branchKey, 1)) + 1, now()->addDays(7));
        }
    }

    public static function userVersion(int $userId): int
    {
        return (int) Cache::get('hrppn:v:user:'.$userId, 1);
    }

    public static function bumpUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $key = 'hrppn:v:user:'.$userId;
        Cache::put($key, ((int) Cache::get($key, 1)) + 1, now()->addDays(7));
    }

    public static function referenceVersion(): int
    {
        return (int) Cache::get('hrppn:v:ref', 1);
    }

    public static function bumpReference(): void
    {
        Cache::put('hrppn:v:ref', ((int) Cache::get('hrppn:v:ref', 1)) + 1, now()->addDays(7));
    }

    public static function registerModelInvalidators(): void
    {
        $dashboardModels = [
            Employment::class,
            LeaveApplication::class,
            Claim::class,
            OvertimeRequest::class,
            PayrollRun::class,
            ProfileUpdateRequest::class,
            Tp1Declaration::class,
            BranchTransfer::class,
            EmployeeDocument::class,
            ServiceEvent::class,
            CalendarEvent::class,
            PublicHoliday::class,
            Position::class,
            Department::class,
            EmploymentType::class,
            Branch::class,
        ];

        $referenceModels = [
            Branch::class,
            Department::class,
            Position::class,
            EmploymentType::class,
            PublicHoliday::class,
        ];

        $bumpForModel = static function (Model $model) use ($referenceModels): void {
            $branchId = $model->getAttribute('branch_id');
            $resolvedBranchId = is_numeric($branchId) ? (int) $branchId : null;

            if ($model instanceof Branch) {
                $resolvedBranchId = (int) $model->getKey();
                Cache::forget('hrppn:ppn_branch_id');
            }

            if ($model instanceof BranchTransfer) {
                $fromId = $model->getAttribute('from_branch_id');
                $toId = $model->getAttribute('to_branch_id');
                if (is_numeric($fromId)) {
                    self::bumpDashboard((int) $fromId);
                }
                if (is_numeric($toId)) {
                    self::bumpDashboard((int) $toId);
                }
            }

            self::bumpDashboard($resolvedBranchId);

            if (in_array($model::class, $referenceModels, true)) {
                self::bumpReference();
            }

            if ($model instanceof Employee) {
                $userId = $model->getAttribute('user_id');
                $originalUserId = $model->getOriginal('user_id');
                if (is_numeric($userId)) {
                    self::bumpUser((int) $userId);
                }
                if (is_numeric($originalUserId) && (int) $originalUserId !== (int) $userId) {
                    self::bumpUser((int) $originalUserId);
                }
                self::bumpDashboard(null);
            }

            if ($model instanceof Employment) {
                self::bumpReference();
            }

            if ($model instanceof User) {
                self::bumpUser((int) $model->getKey());
            }
        };

        $trackedModels = array_values(array_unique([
            ...$dashboardModels,
            Employee::class,
            User::class,
        ]));

        foreach ($trackedModels as $modelClass) {
            $modelClass::saved($bumpForModel);
            $modelClass::deleted($bumpForModel);

            Event::listen("eloquent.restored: {$modelClass}", $bumpForModel);
        }
    }
}
