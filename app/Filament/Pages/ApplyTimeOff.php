<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Leave\LeaveEntitlementService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * @property Schema $form
 */
class ApplyTimeOff extends Page
{
    protected string $view = 'filament.pages.apply-time-off';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 3;

    protected static bool $shouldRegisterNavigation = false;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('hrppn.nav.apply.timeoff');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.apply_time_off.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.apply');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function mount(): void
    {
        $employment = $this->resolveActiveEmployment();
        $defaultLeaveTypeId = null;

        if ($employment !== null) {
            $defaultLeaveTypeId = $this->getVisibleHalfDayEntitlements(
                $employment,
                CarbonImmutable::now('Asia/Kuala_Lumpur')->year,
            )->first()?->leave_type_id;
        }

        $this->form->fill([
            'leave_type_id' => $defaultLeaveTypeId,
            'work_date' => CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString(),
            'half_day_period' => HalfDayPeriod::Morning->value,
            'reason' => null,
            'supporting_document_path' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $employment = $this->resolveActiveEmployment();
        /** @var array<int, Collection<int, LeaveEntitlement>> $halfDayCache */
        $halfDayCache = [];
        $loadHalfDayEntitlements = function (int $year) use ($employment, &$halfDayCache): Collection {
            if ($employment === null) {
                return collect();
            }

            return $halfDayCache[$year] ??= $this->getVisibleHalfDayEntitlements($employment, $year);
        };

        return $schema
            ->columns(1)
            ->components([
                Section::make(__('hrppn.apply_time_off.form_heading'))
                    ->description(__('hrppn.apply_time_off.form_desc'))
                    ->icon('heroicon-o-clock')
                    ->iconColor('primary')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        Select::make('leave_type_id')
                            ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                            ->options(function (Get $get) use ($loadHalfDayEntitlements): array {
                                $year = $this->resolveTimeOffYear($get('work_date'));

                                return $loadHalfDayEntitlements($year)
                                    ->mapWithKeys(function (LeaveEntitlement $entitlement): array {
                                        $available = number_format($entitlement->available_days, 1);
                                        $label = $entitlement->leaveType->localized_name.' ('
                                            .__('hrppn.resources.my_leave.balance_option', ['days' => $available]).')';

                                        return [$entitlement->leave_type_id => $label];
                                    })
                                    ->all();
                            })
                            ->required()
                            ->live(),

                        TextEntry::make('available_balance_preview')
                            ->label(__('hrppn.resources.my_leave.available_balance_label'))
                            ->badge()
                            ->color(fn (Get $get): string => $this->resolveTimeOffBalancePreview($employment, $get, $loadHalfDayEntitlements)['color'])
                            ->state(fn (Get $get): string => $this->resolveTimeOffBalancePreview($employment, $get, $loadHalfDayEntitlements)['text']),

                        DatePicker::make('work_date')
                            ->label(__('hrppn.apply_time_off.work_date'))
                            ->required()
                            ->live(),

                        Select::make('half_day_period')
                            ->label(__('hrppn.resources.leave_application.fields.half_day_period'))
                            ->options(HalfDayPeriod::options())
                            ->default(HalfDayPeriod::Morning->value)
                            ->required(),

                        Textarea::make('reason')
                            ->label(__('hrppn.resources.leave_application.fields.reason'))
                            ->required()
                            ->rows(3)
                            ->columnSpanFull(),

                        FileUpload::make('supporting_document_path')
                            ->label(__('hrppn.resources.leave_application.fields.supporting_document'))
                            ->disk('private')
                            ->directory('leave-documents')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $employment = $this->resolveActiveEmployment();
        if ($employment === null) {
            Notification::make()
                ->title(__('hrppn.my_profile.no_linked_employee'))
                ->danger()
                ->send();

            return;
        }

        $state = $this->form->getState();

        try {
            $period = HalfDayPeriod::from((string) $state['half_day_period']);
            $workDate = CarbonImmutable::parse((string) $state['work_date']);
            $leaveTypeId = (int) $state['leave_type_id'];

            if (! $this->getVisibleHalfDayEntitlements($employment, $workDate->year)->contains('leave_type_id', $leaveTypeId)) {
                throw new LogicException(__('hrppn.errors.leave_type_not_assigned'));
            }

            app(LeaveApplicationService::class)->submit(
                employment: $employment,
                leaveTypeId: $leaveTypeId,
                startDate: $workDate,
                endDate: $workDate,
                reason: (string) $state['reason'],
                isHalfDay: true,
                halfDayPeriod: $period,
                supportingDocumentPath: isset($state['supporting_document_path']) && is_string($state['supporting_document_path']) && $state['supporting_document_path'] !== ''
                    ? $state['supporting_document_path']
                    : null,
            );

            $this->mount();

            Notification::make()
                ->title(__('hrppn.apply_time_off.submitted_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function cancelRequest(int $id): void
    {
        /** @var User|null $actor */
        $actor = Auth::user();
        if ($actor === null) {
            return;
        }

        /** @var LeaveApplication $application */
        $application = LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $actor->getKey()))
            ->findOrFail($id);

        if ($application->status !== LeaveStatus::Pending || ! Gate::allows('delete', $application)) {
            return;
        }

        try {
            app(LeaveApplicationService::class)->cancel($application, $actor);

            Notification::make()
                ->title(__('hrppn.resources.leave_application.actions.cancelled_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'employee'])
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }

    /**
     * @return Collection<int, LeaveEntitlement>
     */
    protected function getVisibleHalfDayEntitlements(Employment $employment, int $year): Collection
    {
        return app(LeaveEntitlementService::class)
            ->getVisibleEntitlementsForApplication($employment, $year)
            ->filter(fn (LeaveEntitlement $entitlement): bool => $entitlement->leaveType->allow_half_day)
            ->values();
    }

    protected function resolveTimeOffYear(mixed $workDate): int
    {
        if (is_string($workDate) && $workDate !== '') {
            return CarbonImmutable::parse($workDate)->year;
        }

        return CarbonImmutable::now('Asia/Kuala_Lumpur')->year;
    }

    /**
     * @param  (callable(int): Collection<int, LeaveEntitlement>)|null  $loader
     * @return array{text: string, color: string}
     */
    protected function resolveTimeOffBalancePreview(?Employment $employment, Get $get, ?callable $loader = null): array
    {
        if ($employment === null) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $typeId = $get('leave_type_id');
        if (! is_numeric($typeId)) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $year = $this->resolveTimeOffYear($get('work_date'));
        $entitlements = $loader !== null ? $loader($year) : $this->getVisibleHalfDayEntitlements($employment, $year);
        /** @var LeaveEntitlement|null $entitlement */
        $entitlement = $entitlements->firstWhere('leave_type_id', (int) $typeId);

        if ($entitlement === null) {
            return ['text' => '-', 'color' => 'gray'];
        }

        return app(LeaveEntitlementService::class)->formatBalancePreview($entitlement, 0.5);
    }

    /**
     * @return Collection<int, LeaveApplication>
     */
    public function recentTimeOffApplications(): Collection
    {
        $userId = Auth::id() ?? 0;

        return LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->with(['leaveType'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->where('is_half_day', true)
            ->latest('applied_at')
            ->limit(15)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'employment' => $this->resolveActiveEmployment(),
            'applications' => $this->recentTimeOffApplications(),
        ];
    }
}
