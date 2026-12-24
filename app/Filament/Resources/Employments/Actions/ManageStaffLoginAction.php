<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Actions;

use App\Actions\Employee\SyncStaffUserAccountAction;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\User;
use App\Support\MalaysianIcParser;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\PermissionRegistrar;

final class ManageStaffLoginAction
{
    public static function make(Closure $resolveRecord): Action
    {
        return Action::make('manageStaffLogin')
            ->label(function () use ($resolveRecord): string {
                $record = $resolveRecord();
                $hasUser = $record instanceof Employment && $record->employee->user_id !== null;

                return $hasUser
                    ? __('hrppn.resources.employment.login_account.manage_button')
                    : __('hrppn.resources.employment.login_account.setup_button');
            })
            ->icon('heroicon-o-key')
            ->color(function () use ($resolveRecord): string {
                $record = $resolveRecord();
                $hasUser = $record instanceof Employment && $record->employee->user_id !== null;

                return $hasUser ? 'gray' : 'primary';
            })
            ->visible(function () use ($resolveRecord): bool {
                $record = $resolveRecord();
                /** @var User|null $actor */
                $actor = Auth::user();

                if (! $record instanceof Employment || $record->is_archived || $actor === null) {
                    return false;
                }

                if (! Gate::allows('update', $record)) {
                    return false;
                }

                $linkedUser = $record->employee->user;
                if ($linkedUser instanceof User && $linkedUser->isSuperAdmin() && ! $actor->isSuperAdmin()) {
                    return false;
                }

                return $actor->can('Create:User') || $actor->can('Update:User');
            })
            ->fillForm(function () use ($resolveRecord): array {
                /** @var Employment $record */
                $record = $resolveRecord();
                $employee = $record->employee;
                $user = $employee->user;

                $currentRole = SystemRole::Staff->value;
                if ($user instanceof User && $record->branch instanceof Branch) {
                    app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch->getKey());
                    $user->unsetRelation('roles');
                    $currentRole = $user->getRoleNames()->first() ?? SystemRole::Staff->value;
                }

                $suggestedEmail = $user?->email;
                if (blank($suggestedEmail) && filled($employee->personal_email)) {
                    $suggestedEmail = $employee->personal_email;
                }

                return [
                    'mode' => 'create',
                    'existing_user_id' => $user?->getKey(),
                    'ic_no_display' => filled($employee->ic_no) ? MalaysianIcParser::normalize($employee->ic_no) : '-',
                    'name' => ($user instanceof User ? $user->name : null) ?? $employee->full_name,
                    'email' => $suggestedEmail,
                    'password' => null,
                    'role_name' => $currentRole,
                    'is_active' => $user !== null ? (bool) $user->is_active : true,
                ];
            })
            ->form(function () use ($resolveRecord): array {
                /** @var Employment $record */
                $record = $resolveRecord();
                $employee = $record->employee;
                $linkedUser = $employee->user;
                /** @var User|null $actor */
                $actor = Auth::user();
                $isSelfNonSuperAdmin = $linkedUser instanceof User
                    && $actor instanceof User
                    && $actor->is($linkedUser)
                    && ! $actor->isSuperAdmin();

                return [
                    Radio::make('mode')
                        ->label(__('hrppn.resources.employment.login_account.mode_label'))
                        ->options([
                            'create' => __('hrppn.resources.employment.login_account.mode_create'),
                            'link' => __('hrppn.resources.employment.login_account.mode_link'),
                        ])
                        ->default('create')
                        ->inline()
                        ->live()
                        ->visible(fn (): bool => $linkedUser === null),

                    Select::make('existing_user_id')
                        ->label(__('hrppn.resources.employment.login_account.existing_user'))
                        ->options(function () use ($record, $employee, $actor): array {
                            return User::query()
                                ->whereHas('branches', fn ($q) => $q->whereKey($record->branch_id))
                                ->whereDoesntHave('employee', fn ($q) => $q->whereKeyNot($employee->getKey()))
                                ->orderBy('name')
                                ->get()
                                ->filter(fn (User $u): bool => $actor?->isSuperAdmin() === true || ! $u->isSuperAdmin())
                                ->mapWithKeys(fn (User $u): array => [$u->getKey() => "{$u->name} ({$u->email})"])
                                ->all();
                        })
                        ->searchable()
                        ->required(fn (Get $get): bool => $linkedUser === null && $get('mode') === 'link')
                        ->visible(fn (Get $get): bool => $linkedUser === null && $get('mode') === 'link'),

                    TextInput::make('ic_no_display')
                        ->label(__('hrppn.resources.employment.login_account.login_ic_label'))
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText(__('hrppn.resources.employment.login_account.login_ic_helper'))
                        ->visible(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link'),

                    TextInput::make('name')
                        ->label(__('hrppn.resources.employment.login_account.account_name'))
                        ->required(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link')
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link'),

                    TextInput::make('email')
                        ->label(__('hrppn.resources.employment.login_account.account_email'))
                        ->email()
                        ->required(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link')
                        ->maxLength(255)
                        ->helperText(fn (): ?string => filled($employee->personal_email)
                            ? __('hrppn.resources.employment.login_account.email_from_profile_helper')
                            : null)
                        ->unique(
                            table: 'users',
                            column: 'email',
                            ignorable: $linkedUser,
                            ignoreRecord: false,
                        )
                        ->visible(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link'),

                    TextInput::make('password')
                        ->label($linkedUser !== null
                            ? __('hrppn.resources.employment.login_account.password_reset')
                            : __('hrppn.resources.employment.login_account.password_new'))
                        ->password()
                        ->revealable()
                        ->helperText(__('hrppn.resources.employment.login_account.password_helper'))
                        ->rule(Password::defaults())
                        ->required(fn (Get $get): bool => $linkedUser === null && $get('mode') !== 'link')
                        ->visible(fn (Get $get): bool => $linkedUser !== null || $get('mode') !== 'link'),

                    Select::make('role_name')
                        ->label(__('hrppn.resources.employment.login_account.role_label'))
                        ->options(fn (): array => $record->branch instanceof Branch
                            ? SyncStaffUserAccountAction::allowedRoleOptions($record->branch, $actor)
                            : SystemRole::options())
                        ->default(SystemRole::Staff->value)
                        ->helperText(__('hrppn.resources.employment.login_account.role_helper'))
                        ->disabled($isSelfNonSuperAdmin)
                        ->dehydrated(! $isSelfNonSuperAdmin)
                        ->required(! $isSelfNonSuperAdmin),

                    Toggle::make('is_active')
                        ->label(__('hrppn.resources.employment.login_account.is_active'))
                        ->default(true),
                ];
            })
            ->extraModalFooterActions(function (Action $action) use ($resolveRecord): array {
                $record = $resolveRecord();
                if (! $record instanceof Employment || $record->employee->user_id === null) {
                    return [];
                }

                return [
                    Action::make('unlinkStaffLogin')
                        ->label(__('hrppn.resources.employment.login_account.unlink_button'))
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription(__('hrppn.resources.employment.login_account.unlink_confirm'))
                        ->action(function (Page $livewire) use ($record): void {
                            app(SyncStaffUserAccountAction::class)->unlink($record);
                            $record->unsetRelation('employee');

                            Notification::make()
                                ->title(__('hrppn.resources.employment.login_account.unlinked_notice'))
                                ->success()
                                ->send();

                            $livewire->unmountAction(true);
                        }),
                ];
            })
            ->action(function (array $data) use ($resolveRecord): void {
                /** @var Employment $record */
                $record = $resolveRecord();
                /** @var User $actor */
                $actor = Auth::user();

                $user = app(SyncStaffUserAccountAction::class)->execute($record, $data, $actor);
                $record->unsetRelation('employee');

                Notification::make()
                    ->title(__('hrppn.resources.employment.login_account.saved_notice', ['email' => $user->email]))
                    ->success()
                    ->send();
            });
    }
}
