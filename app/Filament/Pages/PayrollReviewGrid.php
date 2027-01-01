<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\ClaimStatus;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryChangeReason;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\Claim;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Services\Payroll\PayrollBulkIncrementService;
use App\Services\Payroll\PayrollPreflightService;
use App\Services\Payroll\PayrollReviewGridService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

class PayrollReviewGrid extends Page
{
    protected string $view = 'filament.pages.payroll-review-grid';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?int $navigationSort = 23;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url(as: 'run')]
    public ?int $selectedRunId = null;

    public string $search = '';

    public string $departmentFilter = '';

    public string $statusFilter = 'all';

    public bool $showIssuesPanel = false;

    /**
     * Cached preflight counts so search/filter/tick clicks avoid ~10 COUNT(*) queries per interaction.
     *
     * @var array<string, int>
     */
    public array $cachedPreflight = [];

    public ?int $cachedPreflightRunId = null;

    protected ?PayrollRun $memoRun = null;

    protected bool $memoRunLoaded = false;

    /**
     * @var Collection<int, PayrollRun>|null
     */
    protected ?Collection $memoRuns = null;

    // Modals state
    public bool $showFinalizeModal = false;

    public bool $lockAfterApprove = true;

    public bool $showCreateRunModal = false;

    public int $newRunYear = 2027;

    public int $newRunMonth = 1;

    public string $newRunType = PayrollRunType::Regular->value;

    public string $newRunPayDate = '';

    public bool $showBreakdownModal = false;

    public ?int $breakdownItemId = null;

    public bool $showNoteModal = false;

    public ?int $noteItemId = null;

    public string $noteItemLabel = '';

    public string $noteText = '';

    public bool $showIncrementModal = false;

    public ?int $incrementItemId = null;

    public string $incrementItemLabel = '';

    public string $incrementMode = 'fixed_rm';

    public string $incrementValue = '';

    public string $incrementReason = SalaryChangeReason::AnnualIncrement->value;

    public string $incrementEffectiveDate = '';

    public bool $incrementGenerateArrears = true;

    public string $incrementNotes = '';

    public bool $showHistoryModal = false;

    public ?int $historyItemId = null;

    public ?int $historyEmploymentId = null;

    public string $historyStaffLabel = '';

    public bool $showClaimsModal = false;

    public ?int $claimsEmploymentId = null;

    public string $claimsStaffLabel = '';

    public bool $showOvertimeModal = false;

    public ?int $overtimeEmploymentId = null;

    public string $overtimeStaffLabel = '';

    public static function getNavigationLabel(): string
    {
        return __('hrppn.payroll_review.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.payroll_review.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('ViewAny:PayrollRun');
    }

    public function mount(): void
    {
        if ($this->selectedRunId !== null) {
            $exists = PayrollRun::query()->whereKey($this->selectedRunId)->exists();
            if (! $exists) {
                $this->selectedRunId = null;
            }
        }

        if ($this->selectedRunId === null) {
            $this->selectedRunId = PayrollRun::query()
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('id')
                ->value('id');
        }

        $this->ensureDraftComputed();
        $this->refreshPreflightCache();
    }

    public function updatedSelectedRunId(): void
    {
        $this->search = '';
        $this->departmentFilter = '';
        $this->statusFilter = 'all';
        $this->showFinalizeModal = false;
        $this->showBreakdownModal = false;
        $this->showNoteModal = false;
        $this->showIncrementModal = false;
        $this->showHistoryModal = false;
        $this->showClaimsModal = false;
        $this->showOvertimeModal = false;
        $this->showIssuesPanel = false;
        $this->memoRun = null;
        $this->memoRunLoaded = false;
        $this->cachedPreflight = [];
        $this->cachedPreflightRunId = null;
        $this->ensureDraftComputed();
        $this->refreshPreflightCache();
    }

    protected function ensureDraftComputed(): void
    {
        $run = $this->getSelectedRun();
        if (
            $run === null
            || $run->status !== PayrollStatus::Draft
            || ! $this->canEditRun($run)
            || PayrollItem::query()->where('payroll_run_id', $run->getKey())->exists()
        ) {
            return;
        }

        app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
        $this->memoRunLoaded = false;
        $this->memoRuns = null;

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.auto_computed'))
            ->info()
            ->send();
    }

    protected function refreshPreflightCache(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            $this->cachedPreflight = [];
            $this->cachedPreflightRunId = null;

            return;
        }

        $this->cachedPreflight = app(PayrollPreflightService::class)->inspect($run);
        $this->cachedPreflightRunId = (int) $run->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $runs = $this->getAvailableRuns();
        $run = $this->getSelectedRun();
        $grid = null;
        $issues = null;

        if ($run !== null) {
            $service = app(PayrollReviewGridService::class);
            $items = $service->loadRunItems($run);

            if ($this->cachedPreflightRunId !== (int) $run->getKey() || $this->cachedPreflight === []) {
                $this->refreshPreflightCache();
            }

            $grid = $service->buildGrid(
                run: $run,
                search: $this->search,
                departmentName: $this->departmentFilter !== '' ? $this->departmentFilter : null,
                statusFilter: $this->statusFilter,
                preloadedItems: $items,
            );

            $issues = $service->detectOverlookedIssues(
                run: $run,
                preloadedItems: $items,
                preloadedPreflight: $this->cachedPreflight,
            );
        }

        return [
            'runs' => $runs,
            'run' => $run,
            'grid' => $grid,
            'issues' => $issues,
        ];
    }

    public function getSelectedRun(): ?PayrollRun
    {
        if ($this->selectedRunId === null) {
            return null;
        }

        if ($this->memoRunLoaded && $this->memoRun?->getKey() === $this->selectedRunId) {
            return $this->memoRun;
        }

        $this->memoRunLoaded = true;
        $this->memoRun = PayrollRun::query()->with(['approver', 'computer'])->find($this->selectedRunId);

        return $this->memoRun;
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    public function getAvailableRuns(): Collection
    {
        return $this->memoRuns ??= PayrollRun::query()
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getGridData(): ?array
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return null;
        }

        return app(PayrollReviewGridService::class)->buildGrid(
            run: $run,
            search: $this->search,
            departmentName: $this->departmentFilter !== '' ? $this->departmentFilter : null,
            statusFilter: $this->statusFilter,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getIssuesData(): ?array
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return null;
        }

        return app(PayrollReviewGridService::class)->detectOverlookedIssues($run);
    }

    public function getBreakdownItem(): ?PayrollItem
    {
        if ($this->breakdownItemId === null) {
            return null;
        }

        return PayrollItem::query()
            ->with('lines')
            ->find($this->breakdownItemId);
    }

    public function canCreateRun(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('Create:PayrollRun');
    }

    public function openCreateRunModal(): void
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $this->newRunYear = $now->year;
        $this->newRunMonth = $now->month;
        $this->newRunType = PayrollRunType::Regular->value;
        $this->newRunPayDate = $now->endOfMonth()->toDateString();
        $this->showCreateRunModal = true;
    }

    public function closeCreateRunModal(): void
    {
        $this->showCreateRunModal = false;
    }

    public function updatedNewRunYear(): void
    {
        $this->syncNewRunPayDate();
    }

    public function updatedNewRunMonth(): void
    {
        $this->syncNewRunPayDate();
    }

    protected function syncNewRunPayDate(): void
    {
        if ($this->newRunYear >= 2020 && $this->newRunYear <= 2050 && $this->newRunMonth >= 1 && $this->newRunMonth <= 12) {
            $this->newRunPayDate = CarbonImmutable::create($this->newRunYear, $this->newRunMonth, 1)->endOfMonth()->toDateString();
        }
    }

    public function createMonthRun(): void
    {
        if (! $this->canCreateRun()) {
            return;
        }

        $this->validate([
            'newRunYear' => ['required', 'integer', 'min:2020', 'max:2050'],
            'newRunMonth' => ['required', 'integer', 'min:1', 'max:12'],
            'newRunType' => ['required', 'string'],
            'newRunPayDate' => ['required', 'date'],
        ]);

        $branchId = app(BranchContext::class)->id();
        $existing = PayrollRun::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('year', $this->newRunYear)
            ->where('month', $this->newRunMonth)
            ->where('run_type', $this->newRunType)
            ->first();

        if ($existing !== null) {
            $this->selectedRunId = (int) $existing->getKey();
            $this->showCreateRunModal = false;
            $this->memoRunLoaded = false;
            $this->memoRuns = null;
            $this->ensureDraftComputed();
            $this->refreshPreflightCache();

            Notification::make()
                ->title(__('hrppn.payroll_review.notices.run_already_exists'))
                ->info()
                ->send();

            return;
        }

        $run = PayrollRun::query()->create([
            'year' => $this->newRunYear,
            'month' => $this->newRunMonth,
            'run_type' => $this->newRunType,
            'pay_date' => $this->newRunPayDate,
            'status' => PayrollStatus::Draft,
        ]);

        app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);

        $this->selectedRunId = (int) $run->getKey();
        $this->search = '';
        $this->departmentFilter = '';
        $this->statusFilter = 'all';
        $this->showCreateRunModal = false;
        $this->memoRunLoaded = false;
        $this->memoRuns = null;
        $this->refreshPreflightCache();

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.run_created'))
            ->success()
            ->send();
    }

    /**
     * @return array<int, string>
     */
    public function getMonthOptions(): array
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = CarbonImmutable::createFromDate(2026, $m, 1)
                ->locale(app()->getLocale())
                ->translatedFormat('F');
        }

        return $months;
    }

    /**
     * @return array<string, string>
     */
    public function getRunTypeOptions(): array
    {
        return PayrollRunType::options();
    }

    public function canEditRun(?PayrollRun $run = null): bool
    {
        $run ??= $this->getSelectedRun();

        return $run !== null && ! $run->isLocked() && Gate::allows('compute', $run);
    }

    public function canApproveRun(?PayrollRun $run = null): bool
    {
        $run ??= $this->getSelectedRun();

        return $run !== null
            && $run->status === PayrollStatus::Computed
            && Gate::allows('approve', $run);
    }

    public function canLockRun(?PayrollRun $run = null): bool
    {
        $run ??= $this->getSelectedRun();

        return $run !== null
            && $run->status === PayrollStatus::Approved
            && Gate::allows('lock', $run);
    }

    public function toggleReview(int $itemId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || $run->isLocked() || ! Gate::allows('update', $run)) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->find($itemId);

        if ($item === null) {
            return;
        }

        $nextState = ! $item->is_reviewed;
        $item->update([
            'is_reviewed' => $nextState,
            'reviewed_by' => $nextState ? Auth::id() : null,
            'reviewed_at' => $nextState ? now() : null,
        ]);
    }

    public function tickAllFiltered(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || $run->isLocked() || ! Gate::allows('update', $run)) {
            return;
        }

        $grid = $this->getGridData();
        if ($grid === null || $grid['rows'] === []) {
            return;
        }

        $ids = collect($grid['rows'])
            ->where('is_reviewed', false)
            ->pluck('item_id')
            ->all();

        if ($ids === []) {
            Notification::make()
                ->title(__('hrppn.payroll_review.notices.already_all_ticked'))
                ->info()
                ->send();

            return;
        }

        PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->whereIn('id', $ids)
            ->update([
                'is_reviewed' => true,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.bulk_ticked', ['count' => count($ids)]))
            ->success()
            ->send();
    }

    public function clearAllTicks(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || $run->isLocked() || ! Gate::allows('update', $run)) {
            return;
        }

        PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->update([
                'is_reviewed' => false,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.ticks_cleared'))
            ->warning()
            ->send();
    }

    public function filterTo(string $status): void
    {
        $this->statusFilter = $status;
        $this->showFinalizeModal = false;
    }

    public function toggleIssuesPanel(): void
    {
        $this->showIssuesPanel = ! $this->showIssuesPanel;
    }

    public function openFinalizeModal(): void
    {
        $this->refreshPreflightCache();
        $this->showFinalizeModal = true;
    }

    public function closeFinalizeModal(): void
    {
        $this->showFinalizeModal = false;
    }

    public function approveRun(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || ! $this->canApproveRun($run)) {
            return;
        }

        $this->refreshPreflightCache();
        $issues = app(PayrollReviewGridService::class)->detectOverlookedIssues($run, preloadedPreflight: $this->cachedPreflight);
        if ($issues['has_blocking']) {
            $this->showFinalizeModal = true;
            $this->showIssuesPanel = true;

            Notification::make()
                ->title(__('hrppn.payroll_review.notices.must_tick_all', ['count' => count($issues['unreviewed_items'])]))
                ->danger()
                ->send();

            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $runner = app(PayrollRunnerService::class);
        $run = $runner->approve($run, $user);

        $locked = false;
        if ($this->lockAfterApprove && Gate::allows('lock', $run)) {
            $runner->lock($run);
            $locked = true;
        }

        $this->memoRunLoaded = false;
        $this->memoRuns = null;
        $this->showFinalizeModal = false;

        Notification::make()
            ->title($locked
                ? __('hrppn.payroll_review.notices.approved_and_locked')
                : __('hrppn.payroll_review.notices.approved_success'))
            ->success()
            ->send();
    }

    public function lockRun(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || ! $this->canLockRun($run)) {
            return;
        }

        app(PayrollRunnerService::class)->lock($run);
        $this->memoRunLoaded = false;
        $this->memoRuns = null;

        Notification::make()
            ->title(__('hrppn.resources.payroll_run.actions.locked_notice'))
            ->success()
            ->send();
    }

    public function recomputeRun(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || ! $this->canEditRun($run)) {
            return;
        }

        app(PayrollRunnerService::class)->compute($run, Auth::id() ? (int) Auth::id() : null);
        $this->memoRunLoaded = false;
        $this->memoRuns = null;
        $this->refreshPreflightCache();

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.recomputed'))
            ->success()
            ->send();
    }

    public function openBreakdown(int $itemId): void
    {
        $this->breakdownItemId = $itemId;
        $this->showBreakdownModal = true;
    }

    public function closeBreakdown(): void
    {
        $this->showBreakdownModal = false;
        $this->breakdownItemId = null;
    }

    public function openNoteModal(int $itemId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->find($itemId);

        if ($item === null) {
            return;
        }

        $this->noteItemId = $item->getKey();
        $this->noteItemLabel = "{$item->staff_no} — {$item->employee_name}";
        $this->noteText = (string) ($item->review_note ?? '');
        $this->showNoteModal = true;
    }

    public function saveReviewNote(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || $this->noteItemId === null || $run->isLocked() || ! Gate::allows('update', $run)) {
            return;
        }

        $trimmed = trim($this->noteText);

        PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->whereKey($this->noteItemId)
            ->update([
                'review_note' => $trimmed !== '' ? $trimmed : null,
            ]);

        $this->showNoteModal = false;
        $this->noteItemId = null;
        $this->noteText = '';

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.note_saved'))
            ->success()
            ->send();
    }

    public function closeNoteModal(): void
    {
        $this->showNoteModal = false;
        $this->noteItemId = null;
    }

    public function openIncrementModal(int $itemId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || ! $this->canEditRun($run)) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->find($itemId);

        if ($item === null) {
            return;
        }

        $this->incrementItemId = $item->getKey();
        $this->incrementItemLabel = "{$item->staff_no} — {$item->employee_name}";
        $this->incrementMode = 'fixed_rm';
        $this->incrementValue = '';
        $this->incrementReason = SalaryChangeReason::AnnualIncrement->value;
        $this->incrementEffectiveDate = CarbonImmutable::create($run->year, $run->month, 1)->toDateString();
        $this->incrementGenerateArrears = true;
        $this->incrementNotes = '';
        $this->showIncrementModal = true;
    }

    public function closeIncrementModal(): void
    {
        $this->showIncrementModal = false;
        $this->incrementItemId = null;
    }

    public function saveIncrement(): void
    {
        $run = $this->getSelectedRun();
        if ($run === null || $this->incrementItemId === null || ! $this->canEditRun($run)) {
            return;
        }

        $this->validate([
            'incrementMode' => ['required', 'in:fixed_rm,percent,new_salary'],
            'incrementValue' => ['required', 'numeric', 'min:0.01'],
            'incrementReason' => ['required', 'string'],
            'incrementEffectiveDate' => ['required', 'date'],
        ]);

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->find($this->incrementItemId);

        if ($item === null) {
            return;
        }

        app(PayrollBulkIncrementService::class)->apply([
            [
                'employment_id' => $item->employment_id,
                'mode' => $this->incrementMode,
                'value' => (float) $this->incrementValue,
                'reason' => $this->incrementReason,
                'effective_date' => $this->incrementEffectiveDate,
                'generate_arrears' => $this->incrementGenerateArrears,
                'notes' => $this->incrementNotes !== '' ? $this->incrementNotes : null,
            ],
        ], $run);

        app(PayrollRunnerService::class)->computeSingleEmployee(
            $run,
            $item->employment_id,
            Auth::id() ? (int) Auth::id() : null,
        );

        $this->memoRunLoaded = false;
        $this->memoRuns = null;
        $this->refreshPreflightCache();
        $this->showIncrementModal = false;
        $this->incrementItemId = null;

        Notification::make()
            ->title(__('hrppn.payroll_review.notices.increment_saved'))
            ->success()
            ->send();
    }

    public function openHistoryModal(int $employmentId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->where('employment_id', $employmentId)
            ->first();

        if ($item === null) {
            return;
        }

        $this->historyItemId = $item->getKey();
        $this->historyEmploymentId = $item->employment_id;
        $this->historyStaffLabel = "{$item->staff_no} — {$item->employee_name}";
        $this->showHistoryModal = true;
    }

    public function closeHistoryModal(): void
    {
        $this->showHistoryModal = false;
        $this->historyItemId = null;
        $this->historyEmploymentId = null;
    }

    public function openIncrementFromHistory(): void
    {
        $itemId = $this->historyItemId;
        $this->closeHistoryModal();

        if ($itemId !== null) {
            $this->openIncrementModal($itemId);
        }
    }

    /**
     * @return Collection<int, SalaryHistory>
     */
    public function getHistoryModalEntries(): Collection
    {
        if ($this->historyEmploymentId === null) {
            return collect();
        }

        return SalaryHistory::query()
            ->with('creator')
            ->where('employment_id', $this->historyEmploymentId)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get();
    }

    public function openClaimsModal(int $employmentId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->where('employment_id', $employmentId)
            ->first();

        if ($item === null) {
            return;
        }

        $this->claimsEmploymentId = $employmentId;
        $this->claimsStaffLabel = "{$item->staff_no} — {$item->employee_name}";
        $this->showClaimsModal = true;
    }

    public function closeClaimsModal(): void
    {
        $this->showClaimsModal = false;
        $this->claimsEmploymentId = null;
    }

    /**
     * @return Collection<int, Claim>
     */
    public function getClaimsForModal(): Collection
    {
        $run = $this->getSelectedRun();
        if ($run === null || $this->claimsEmploymentId === null) {
            return collect();
        }

        return Claim::query()
            ->withoutGlobalScope('branch')
            ->with(['employee', 'employment', 'items.claimType'])
            ->where('employment_id', $this->claimsEmploymentId)
            ->where('status', ClaimStatus::Approved->value)
            ->where('pay_with_payroll', true)
            ->where(function ($q) use ($run): void {
                $q->where('payroll_run_id', $run->getKey())
                    ->orWhere(function ($unlinked) use ($run): void {
                        $unlinked->whereNull('payroll_run_id')
                            ->where(function ($period) use ($run): void {
                                $period->where('claim_year', '<', $run->year)
                                    ->orWhere(function ($sameYear) use ($run): void {
                                        $sameYear->where('claim_year', $run->year)
                                            ->where('claim_month', '<=', $run->month);
                                    });
                            });
                    });
            })
            ->orderByDesc('id')
            ->get();
    }

    public function openOvertimeModal(int $employmentId): void
    {
        $run = $this->getSelectedRun();
        if ($run === null) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->where('payroll_run_id', $run->getKey())
            ->where('employment_id', $employmentId)
            ->first();

        if ($item === null) {
            return;
        }

        $this->overtimeEmploymentId = $employmentId;
        $this->overtimeStaffLabel = "{$item->staff_no} — {$item->employee_name}";
        $this->showOvertimeModal = true;
    }

    public function closeOvertimeModal(): void
    {
        $this->showOvertimeModal = false;
        $this->overtimeEmploymentId = null;
    }

    /**
     * @return Collection<int, OvertimeRequest>
     */
    public function getOvertimeForModal(): Collection
    {
        $run = $this->getSelectedRun();
        if ($run === null || $this->overtimeEmploymentId === null) {
            return collect();
        }

        $periodEnd = CarbonImmutable::create($run->year, $run->month, 1)->endOfMonth();

        return OvertimeRequest::query()
            ->withoutGlobalScope('branch')
            ->with('reviewer')
            ->where('employment_id', $this->overtimeEmploymentId)
            ->where('status', OvertimeStatus::Approved->value)
            ->where(function ($q) use ($run, $periodEnd): void {
                $q->where('payroll_run_id', $run->getKey())
                    ->orWhere(function ($unlinked) use ($periodEnd): void {
                        $unlinked->whereNull('payroll_run_id')
                            ->whereDate('work_date', '<=', $periodEnd->toDateString());
                    });
            })
            ->orderBy('work_date')
            ->get();
    }

    public function getStaffProfileUrl(int $employmentId): string
    {
        return EmploymentResource::getUrl('view', ['record' => $employmentId]);
    }

    public function getSalaryIncrementsUrl(): string
    {
        return SalaryIncrements::getUrl();
    }

    public function getRunDetailUrl(PayrollRun $run): string
    {
        return PayrollRunResource::getUrl('view', ['record' => $run]);
    }

    /**
     * @return array<string, string>
     */
    public function getIncrementReasonOptions(): array
    {
        return SalaryChangeReason::options();
    }
}
