<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;
use Spatie\Permission\PermissionRegistrar;

class EditProfile extends BaseEditProfile
{
    protected Width|string|null $maxWidth = Width::FiveExtraLarge;

    public static function isSimple(): bool
    {
        return true;
    }

    public function getMaxWidth(): Width|string|null
    {
        return Width::FiveExtraLarge;
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.account_profile.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('hrppn.account_profile.subheading');
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel(false)
            ->model($this->getUser())
            ->operation('edit')
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.account_profile.account_section'))
                    ->description(__('hrppn.account_profile.account_section_desc'))
                    ->icon('heroicon-o-user-circle')
                    ->iconColor('primary')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        $this->getNameFormComponent()
                            ->columnSpanFull(),

                        $this->getEmailFormComponent(),

                        Select::make('locale')
                            ->label(__('hrppn.account_profile.locale'))
                            ->options(config('hrppn.locales', [
                                'ms' => 'Bahasa Melayu',
                                'en' => 'English',
                            ]))
                            ->default('ms')
                            ->required(),
                    ]),

                Section::make(__('hrppn.account_profile.password_section'))
                    ->description(__('hrppn.account_profile.password_section_desc'))
                    ->icon('heroicon-o-lock-closed')
                    ->iconColor('warning')
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        $this->getPasswordFormComponent()
                            ->helperText(__('hrppn.account_profile.password_helper')),

                        $this->getPasswordConfirmationFormComponent(),

                        $this->getCurrentPasswordFormComponent()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 12])
                    ->schema([
                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'xl' => 4])
                            ->schema([
                                $this->getAccountSummaryComponent(),
                                ...Arr::wrap($this->getMultiFactorAuthenticationContentComponent()),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'xl' => 8])
                            ->schema([
                                $this->getFormContentComponent(),
                            ]),
                    ]),
            ]);
    }

    protected function getAccountSummaryComponent(): Component
    {
        /** @var User $user */
        $user = $this->getUser();

        return Section::make(__('hrppn.account_profile.summary_section'))
            ->icon('heroicon-o-identification')
            ->iconColor('primary')
            ->compact()
            ->columns(2)
            ->schema([
                TextEntry::make('summary_name')
                    ->label(__('hrppn.resources.user.fields.name'))
                    ->columnSpanFull()
                    ->state(fn (): string => $user->name),

                TextEntry::make('summary_status')
                    ->label(__('hrppn.account_profile.status'))
                    ->badge()
                    ->color($user->is_active ? 'success' : 'danger')
                    ->state(fn (): string => $user->is_active
                        ? __('hrppn.account_profile.active')
                        : __('hrppn.account_profile.inactive')),

                TextEntry::make('summary_2fa')
                    ->label(__('hrppn.account_profile.two_factor'))
                    ->badge()
                    ->visible(fn (): bool => Filament::hasMultiFactorAuthentication())
                    ->color($user->hasTwoFactorEnabled() ? 'success' : 'warning')
                    ->state(fn (): string => $user->hasTwoFactorEnabled()
                        ? __('hrppn.account_profile.two_factor_on')
                        : __('hrppn.account_profile.two_factor_off')),

                TextEntry::make('summary_role')
                    ->label(__('hrppn.account_profile.role'))
                    ->badge()
                    ->color('primary')
                    ->state(function () use ($user): string {
                        $tenant = Filament::getTenant() ?? $user->branches()->first();
                        if ($tenant instanceof Branch) {
                            app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->getKey());
                            $user->unsetRelation('roles');
                        }

                        $roleName = $user->getRoleNames()->first();
                        if (! is_string($roleName)) {
                            return $user->isSuperAdmin() ? SystemRole::SuperAdmin->getLabel() : '-';
                        }

                        return SystemRole::tryFrom($roleName)?->getLabel() ?? $roleName;
                    }),

                TextEntry::make('summary_branches')
                    ->label(__('hrppn.account_profile.branches'))
                    ->badge()
                    ->color('gray')
                    ->state(function () use ($user): string {
                        $codes = $user->branches()->orderBy('code')->pluck('code')->all();

                        return $codes !== [] ? implode(', ', $codes) : ($user->isSuperAdmin() ? 'ALL' : '-');
                    }),

                TextEntry::make('summary_last_login')
                    ->label(__('hrppn.account_profile.last_login'))
                    ->columnSpanFull()
                    ->state(fn (): string => $user->last_login_at?->timezone('Asia/Kuala_Lumpur')->format(config('hrppn.formatting.datetime', 'd/m/Y H:i')) ?? '-'),
            ]);
    }

    protected function getPasswordFormComponent(): TextInput
    {
        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/edit-profile.form.password.label'))
            ->validationAttribute(__('filament-panels::auth/pages/edit-profile.form.password.validation_attribute'))
            ->password()
            ->revealable()
            ->rule(Password::defaults())
            ->showAllValidationMessages()
            ->autocomplete('new-password')
            ->dehydrated(fn (TextInput $component, #[SensitiveParameter] $state): bool => filled($state) && $component->isSaved())
            ->dehydrateStateUsing(fn (#[SensitiveParameter] $state): string => Hash::make($state))
            ->live(debounce: 500)
            ->same('passwordConfirmation');
    }

    protected function getPasswordConfirmationFormComponent(): TextInput
    {
        return TextInput::make('passwordConfirmation')
            ->label(__('filament-panels::auth/pages/edit-profile.form.password_confirmation.label'))
            ->validationAttribute(__('filament-panels::auth/pages/edit-profile.form.password_confirmation.validation_attribute'))
            ->password()
            ->autocomplete('new-password')
            ->revealable()
            ->required(fn (Get $get): bool => filled($get('password')))
            ->visible(fn (Get $get): bool => filled($get('password')))
            ->dehydrated(false);
    }

    protected function getCurrentPasswordFormComponent(): TextInput
    {
        return TextInput::make('currentPassword')
            ->label(__('filament-panels::auth/pages/edit-profile.form.current_password.label'))
            ->validationAttribute(__('filament-panels::auth/pages/edit-profile.form.current_password.validation_attribute'))
            ->belowContent(__('filament-panels::auth/pages/edit-profile.form.current_password.below_content'))
            ->password()
            ->autocomplete('current-password')
            ->rule('bail')
            ->string()
            ->currentPassword(guard: Filament::getAuthGuard())
            ->revealable()
            ->required()
            ->visible(fn (Get $get): bool => filled($get('password')) || ($get('email') !== $this->getUser()->getAttributeValue('email')))
            ->dehydrated(false);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $updated = parent::handleRecordUpdate($record, $data);

        if ($updated instanceof User) {
            if (request()->hasSession()) {
                session(['locale' => $updated->preferredLocale()]);
            }

            App::setLocale($updated->preferredLocale());
        }

        return $updated;
    }
}
