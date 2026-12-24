<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeStatus;
use App\Models\Claim;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\Claim\ClaimService;
use App\Services\Leave\LeaveApplicationService;
use App\Support\BranchContext;
use App\Support\HrppnCache;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class SupervisorApprovals extends Page
{
    protected string $view = 'filament.pages.supervisor-approvals';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.supervisor_approvals.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.supervisor_approvals.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        return static::subordinateEmploymentIds($user)->isNotEmpty();
    }

    /**
     * @return Collection<int, int>
     */
    public static function subordinateEmploymentIds(User $user): Collection
    {
        if (! $user->hasLinkedEmployee()) {
            return collect();
        }

        $branchId = app(BranchContext::class)->id() ?? 0;
        $userId = (int) $user->getKey();
        $cacheKey = sprintf(
            'hrppn:subordinates:u%d:b%d:uv%d:rv%d',
            $userId,
            $branchId,
            HrppnCache::userVersion($userId),
            HrppnCache::referenceVersion(),
        );

        /** @var list<int> $ids */
        $ids = Cache::remember($cacheKey, HrppnCache::REFERENCE_TTL_SECONDS, static function () use ($userId): array {
            $ownEmploymentIds = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('is_archived', false)
                ->whereHas('employee', fn (Builder $q): Builder => $q->where('user_id', $userId))
                ->pluck('id');

            if ($ownEmploymentIds->isEmpty()) {
                return [];
            }

            return Employment::query()
                ->where('is_archived', false)
                ->where('status', EmploymentStatus::Active->value)
                ->where(function (Builder $query) use ($ownEmploymentIds): void {
                    $query->whereIn('supervisor_employment_id', $ownEmploymentIds)
                        ->orWhereIn('acting_supervisor_employment_id', $ownEmploymentIds);
                })
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        });

        return collect($ids);
    }

    public function approveLeave(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var LeaveApplication $application */
        $application = LeaveApplication::query()->findOrFail($id);
        if (! Gate::allows('approve', $application)) {
            abort(403);
        }

        app(LeaveApplicationService::class)->approve($application, $user);

        Notification::make()
            ->title(__('hrppn.resources.leave_application.actions.approved_notice'))
            ->success()
            ->send();
    }

    public function rejectLeave(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var LeaveApplication $application */
        $application = LeaveApplication::query()->findOrFail($id);
        if (! Gate::allows('approve', $application)) {
            abort(403);
        }

        app(LeaveApplicationService::class)->reject($application, $user, __('hrppn.supervisor_approvals.rejected_by_supervisor'));

        Notification::make()
            ->title(__('hrppn.resources.leave_application.actions.rejected_notice'))
            ->warning()
            ->send();
    }

    public function approveOvertime(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var OvertimeRequest $overtime */
        $overtime = OvertimeRequest::query()->findOrFail($id);
        if (! Gate::allows('approve', $overtime)) {
            abort(403);
        }

        $overtime->update([
            'status' => OvertimeStatus::Approved,
            'reviewed_by' => $user->getKey(),
            'reviewed_at' => now(),
        ]);

        Notification::make()
            ->title(__('hrppn.resources.overtime_request.actions.approved_notice'))
            ->success()
            ->send();
    }

    public function rejectOvertime(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var OvertimeRequest $overtime */
        $overtime = OvertimeRequest::query()->findOrFail($id);
        if (! Gate::allows('approve', $overtime)) {
            abort(403);
        }

        $overtime->update([
            'status' => OvertimeStatus::Rejected,
            'reviewed_by' => $user->getKey(),
            'reviewed_at' => now(),
            'decision_notes' => __('hrppn.supervisor_approvals.rejected_by_supervisor'),
        ]);

        Notification::make()
            ->title(__('hrppn.resources.overtime_request.actions.rejected_notice'))
            ->warning()
            ->send();
    }

    public function approveClaim(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var Claim $claim */
        $claim = Claim::query()->findOrFail($id);
        if (! Gate::allows('approve', $claim)) {
            abort(403);
        }

        app(ClaimService::class)->approve($claim, $user);

        Notification::make()
            ->title(__('hrppn.resources.claim.actions.approved_notice'))
            ->success()
            ->send();
    }

    public function rejectClaim(int $id): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var Claim $claim */
        $claim = Claim::query()->findOrFail($id);
        if (! Gate::allows('approve', $claim)) {
            abort(403);
        }

        app(ClaimService::class)->reject($claim, $user, __('hrppn.supervisor_approvals.rejected_by_supervisor'));

        Notification::make()
            ->title(__('hrppn.resources.claim.actions.rejected_notice'))
            ->warning()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $subIds = $user !== null ? static::subordinateEmploymentIds($user) : collect();

        $pendingLeaves = $subIds->isNotEmpty()
            ? LeaveApplication::query()
                ->with(['employment', 'employee', 'leaveType'])
                ->whereIn('employment_id', $subIds)
                ->where('status', LeaveStatus::Pending->value)
                ->orderBy('start_date')
                ->get()
            : collect();

        $pendingOvertimes = $subIds->isNotEmpty()
            ? OvertimeRequest::query()
                ->with(['employment', 'employee'])
                ->whereIn('employment_id', $subIds)
                ->where('status', OvertimeStatus::Pending->value)
                ->orderBy('work_date')
                ->get()
            : collect();

        $pendingClaims = $subIds->isNotEmpty()
            ? Claim::query()
                ->with(['employment', 'employee', 'items.claimType'])
                ->whereIn('employment_id', $subIds)
                ->where('status', ClaimStatus::Pending->value)
                ->orderBy('id')
                ->get()
            : collect();

        return [
            'pendingLeaves' => $pendingLeaves,
            'pendingOvertimes' => $pendingOvertimes,
            'pendingClaims' => $pendingClaims,
        ];
    }
}
