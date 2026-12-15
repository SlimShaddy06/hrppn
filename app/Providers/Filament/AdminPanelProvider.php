<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\EnforceSessionTimeout;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\SetBranchContext;
use App\Http\Middleware\SetUserLocale;
use App\Models\Branch;
use App\Models\User;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(fn (): string => __('hrppn.app.name'))
            ->brandLogo(fn () => view('filament.components.sidebar-brand-logo'))
            ->brandLogoHeight('2.75rem')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: true)
            ->multiFactorAuthentication(
                [
                    AppAuthentication::make()->recoverable(),
                ],
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureTwoFactorEnabled::class)
            ->tenant(Branch::class, slugAttribute: 'code')
            ->tenantMiddleware([
                SetBranchContext::class,
            ], isPersistent: true)
            ->colors([
                'primary' => Color::hex('#0665d0'),
                'warning' => Color::Amber,
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->darkMode(true)
            ->spa(hasPrefetching: true)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->navigationGroups([
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.hr')),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.leave')),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.payroll')),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.organization')),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.security')),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.system')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->plugins([
                FilamentShieldPlugin::make()
                    ->scopeToTenant(false)
                    ->navigationGroup(fn (): string => __('hrppn.nav.groups.security'))
                    ->registerNavigation(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return $user !== null && $user->isSuperAdmin();
                    }),
            ])
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.locale-switcher'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn () => view('filament.components.branch-badge'),
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn (): View|string => (! Filament::auth()->check())
                    ? view('filament.components.login-locale-bar')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_PAGE_START,
                fn (): View|string => request()->routeIs('filament.admin.auth.login')
                    ? view('filament.components.login-branding')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn () => view('filament.components.login-footer'),
            )
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SetUserLocale::class,
                EnforceSessionTimeout::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
