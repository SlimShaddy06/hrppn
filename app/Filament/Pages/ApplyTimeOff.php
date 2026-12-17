<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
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
            $defaultLeaveTypeId = LeaveType::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $employment->branch_id)
                ->where('is_active', true)
                ->where('allow_half_day', true)
                ->orderBy('id')
                ->value('id');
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
        $branchId = $employment instanceof Employment ? $employment->branch_id : 0;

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
                            ->options(fn (): array => LeaveType::query()
                                ->withoutGlobalScope('branch')
                                ->where('branch_id', $branchId)
                                ->where('is_active', true)
                                ->where('allow_half_day', true)
                                ->get()
                                ->mapWithKeys(fn (LeaveType $type): array => [$type->getKey() => $type->localized_name])
                                ->all())
                            ->required()
                            ->columnSpanFull(),

                        DatePicker::make('work_date')
                            ->label(__('hrppn.apply_time_off.work_date'))
                            ->required(),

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

            app(LeaveApplicationService::class)->submit(
                employment: $employment,
                leaveTypeId: (int) $state['leave_type_id'],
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
