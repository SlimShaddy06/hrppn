<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\ProfileUpdateStatus;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * @property Schema $form
 */
class MyProfile extends Page
{
    protected string $view = 'filament.pages.my-profile';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 1;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('hrppn.my_profile.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.my_profile.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.hr');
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
        if ($employment === null) {
            return;
        }

        $employee = $employment->employee;
        $this->form->fill([
            'phone' => $employee->phone,
            'personal_email' => $employee->personal_email,
            'permanent_address' => $employee->permanent_address,
            'correspondence_address' => $employee->correspondence_address,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $employee->bank_account_no,
            'ec_name' => null,
            'ec_relationship' => null,
            'ec_phone' => null,
            'ec_address' => null,
            'ec_is_primary' => false,
            'child_name' => null,
            'child_ic' => null,
            'child_dob' => null,
            'child_tertiary' => false,
            'child_disabled' => false,
            'reason' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('hrppn.my_profile.section_contact'))
                    ->description(__('hrppn.my_profile.section_contact_desc'))
                    ->icon('heroicon-o-phone')
                    ->iconColor('primary')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('phone')
                            ->label(__('hrppn.resources.profile_update_request.fields.phone'))
                            ->tel()
                            ->maxLength(50),

                        TextInput::make('personal_email')
                            ->label(__('hrppn.resources.profile_update_request.fields.personal_email'))
                            ->email()
                            ->maxLength(255),

                        Textarea::make('permanent_address')
                            ->label(__('hrppn.resources.profile_update_request.fields.permanent_address'))
                            ->rows(3),

                        Textarea::make('correspondence_address')
                            ->label(__('hrppn.resources.profile_update_request.fields.correspondence_address'))
                            ->rows(3),
                    ]),

                Section::make(__('hrppn.my_profile.section_bank'))
                    ->description(__('hrppn.my_profile.section_bank_desc'))
                    ->icon('heroicon-o-building-library')
                    ->iconColor('success')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('bank_name')
                            ->label(__('hrppn.resources.profile_update_request.fields.bank_name'))
                            ->maxLength(100),

                        TextInput::make('bank_account_no')
                            ->label(__('hrppn.resources.profile_update_request.fields.bank_account_no'))
                            ->maxLength(50),
                    ]),

                Section::make(__('hrppn.my_profile.section_family'))
                    ->description(__('hrppn.my_profile.section_family_helper'))
                    ->icon('heroicon-o-users')
                    ->iconColor('info')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextInput::make('ec_name')
                            ->label(__('hrppn.relations.emergency_contacts.name'))
                            ->maxLength(255),
                        TextInput::make('ec_relationship')
                            ->label(__('hrppn.relations.emergency_contacts.relationship'))
                            ->maxLength(100),
                        TextInput::make('ec_phone')
                            ->label(__('hrppn.relations.emergency_contacts.phone'))
                            ->maxLength(50),
                        TextInput::make('ec_address')
                            ->label(__('hrppn.relations.emergency_contacts.address'))
                            ->maxLength(255),
                        Checkbox::make('ec_is_primary')
                            ->label(__('hrppn.relations.emergency_contacts.is_primary'))
                            ->columnSpanFull(),

                        TextInput::make('child_name')
                            ->label(__('hrppn.relations.children.name'))
                            ->maxLength(255),
                        TextInput::make('child_ic')
                            ->label(__('hrppn.relations.children.ic_or_birth_cert_no'))
                            ->maxLength(50),
                        DatePicker::make('child_dob')
                            ->label(__('hrppn.relations.children.date_of_birth'))
                            ->columnSpanFull(),
                        Checkbox::make('child_tertiary')
                            ->label(__('hrppn.relations.children.is_studying_tertiary')),
                        Checkbox::make('child_disabled')
                            ->label(__('hrppn.relations.children.is_disabled')),
                    ]),

                Section::make(__('hrppn.resources.profile_update_request.fields.reason'))
                    ->description(__('hrppn.my_profile.section_reason_desc'))
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
                    ->iconColor('gray')
                    ->compact()
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('hrppn.resources.profile_update_request.fields.reason'))
                            ->rows(2),
                    ]),
            ])
            ->statePath('data');
    }

    public function submitRequest(): void
    {
        $employment = $this->resolveActiveEmployment();
        /** @var User|null $user */
        $user = Auth::user();

        if ($employment === null || $user === null) {
            return;
        }

        $state = $this->form->getState();

        try {
            $input = [
                'phone' => $state['phone'] ?? null,
                'personal_email' => $state['personal_email'] ?? null,
                'permanent_address' => $state['permanent_address'] ?? null,
                'correspondence_address' => $state['correspondence_address'] ?? null,
                'bank_name' => $state['bank_name'] ?? null,
                'bank_account_no' => $state['bank_account_no'] ?? null,
            ];

            if (filled($state['ec_name'] ?? null) && filled($state['ec_phone'] ?? null)) {
                $input['new_emergency_contact'] = [
                    'name' => $state['ec_name'],
                    'relationship' => $state['ec_relationship'] ?? '-',
                    'phone' => $state['ec_phone'],
                    'address' => $state['ec_address'] ?? null,
                    'is_primary' => (bool) ($state['ec_is_primary'] ?? false),
                ];
            }

            if (filled($state['child_name'] ?? null)) {
                $input['new_child'] = [
                    'name' => $state['child_name'],
                    'ic_or_birth_cert_no' => $state['child_ic'] ?? null,
                    'date_of_birth' => $state['child_dob'] ?? null,
                    'is_studying_tertiary' => (bool) ($state['child_tertiary'] ?? false),
                    'is_disabled' => (bool) ($state['child_disabled'] ?? false),
                ];
            }

            app(ProfileUpdateRequestService::class)->submit(
                employment: $employment,
                actor: $user,
                input: $input,
                reason: isset($state['reason']) && is_string($state['reason']) ? $state['reason'] : null,
            );

            $this->data['ec_name'] = null;
            $this->data['ec_relationship'] = null;
            $this->data['ec_phone'] = null;
            $this->data['ec_address'] = null;
            $this->data['ec_is_primary'] = false;
            $this->data['child_name'] = null;
            $this->data['child_ic'] = null;
            $this->data['child_dob'] = null;
            $this->data['child_tertiary'] = false;
            $this->data['child_disabled'] = false;
            $this->data['reason'] = null;

            Notification::make()
                ->title(__('hrppn.my_profile.submitted_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->warning()
                ->send();
        }
    }

    public function cancelRequest(int $requestId): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        /** @var ProfileUpdateRequest|null $request */
        $request = ProfileUpdateRequest::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->where('status', ProfileUpdateStatus::Pending->value)
            ->find($requestId);

        if ($request === null) {
            return;
        }

        app(ProfileUpdateRequestService::class)->cancel($request, $user);

        Notification::make()
            ->title(__('hrppn.my_profile.cancelled_notice'))
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employment = $this->resolveActiveEmployment();
        /** @var User|null $user */
        $user = Auth::user();

        $requests = $user !== null
            ? ProfileUpdateRequest::query()
                ->withoutGlobalScope('branch')
                ->with('reviewer')
                ->where('user_id', $user->getKey())
                ->latest('id')
                ->limit(15)
                ->get()
            : collect();

        return [
            'employment' => $employment,
            'employee' => $employment?->employee,
            'requests' => $requests,
        ];
    }

    protected function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'department', 'position', 'grade', 'employmentType', 'employee.emergencyContacts', 'employee.children'])
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }
}
