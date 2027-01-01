<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\ApplyTimeOff;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\MyRecord;
use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use App\Http\Middleware\EnforceSessionTimeout;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\SetBranchContext;
use App\Http\Middleware\SetUserLocale;
use App\Models\Branch;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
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
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(fn (): string => __('hrppn.app.name'))
            ->brandLogo(fn () => view('filament.components.sidebar-brand-logo'))
            ->brandLogoHeight('2.75rem')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: true);

        if (config('hrppn.security.enable_2fa', false)) {
            $panel
                ->multiFactorAuthentication(
                    [
                        AppAuthentication::make()->recoverable(),
                    ],
                    isRequired: true,
                )
                ->multiFactorAuthenticationRequiredMiddlewareName(EnsureTwoFactorEnabled::class);
        }

        return $panel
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
            ->spa()
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->navigationGroups([
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.hr'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.personal'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.apply'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.payroll'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.leave'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.organization'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.security'))
                    ->collapsible(),
                NavigationGroup::make()
                    ->label(fn (): string => __('hrppn.nav.groups.system'))
                    ->collapsible(),
            ])
            ->navigationItems([
                NavigationItem::make()
                    ->key('apply_leave')
                    ->label(fn (): string => __('hrppn.nav.apply.leave'))
                    ->icon('heroicon-o-calendar')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(1)
                    ->visible(fn (): bool => MyLeaveResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_leave_create')
                    ->label(fn (): string => __('hrppn.nav.apply.leave_apply'))
                    ->parentItem('apply_leave')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(1)
                    ->url(fn (): string => MyLeaveResource::getUrl('create'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-leaves.create'))
                    ->visible(fn (): bool => MyLeaveResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_leave_index')
                    ->label(fn (): string => __('hrppn.nav.apply.leave_list'))
                    ->parentItem('apply_leave')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(2)
                    ->url(fn (): string => MyLeaveResource::getUrl('index'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-leaves.index'))
                    ->visible(fn (): bool => MyLeaveResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_claim')
                    ->label(fn (): string => __('hrppn.nav.apply.claim'))
                    ->icon('heroicon-o-receipt-refund')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(2)
                    ->visible(fn (): bool => MyClaimResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_claim_create')
                    ->label(fn (): string => __('hrppn.nav.apply.claim_apply'))
                    ->parentItem('apply_claim')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(1)
                    ->url(fn (): string => MyClaimResource::getUrl('create'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-claims.create'))
                    ->visible(fn (): bool => MyClaimResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_claim_index')
                    ->label(fn (): string => __('hrppn.nav.apply.claim_list'))
                    ->parentItem('apply_claim')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(2)
                    ->url(fn (): string => MyClaimResource::getUrl('index'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-claims.index'))
                    ->visible(fn (): bool => MyClaimResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_timeoff')
                    ->label(fn (): string => __('hrppn.nav.apply.timeoff'))
                    ->icon('heroicon-o-clock')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(3)
                    ->visible(fn (): bool => ApplyTimeOff::canAccess()),

                NavigationItem::make()
                    ->key('apply_timeoff_create')
                    ->label(fn (): string => __('hrppn.nav.apply.timeoff_apply'))
                    ->parentItem('apply_timeoff')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(1)
                    ->url(fn (): string => ApplyTimeOff::getUrl())
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.pages.apply-time-off'))
                    ->visible(fn (): bool => ApplyTimeOff::canAccess()),

                NavigationItem::make()
                    ->key('apply_timeoff_history')
                    ->label(fn (): string => __('hrppn.nav.apply.timeoff_list'))
                    ->parentItem('apply_timeoff')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(2)
                    ->url(fn (): string => MyRecord::getUrl(['tab' => 'timeoff']))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.pages.my-record') && request()->query('tab') === 'timeoff')
                    ->visible(fn (): bool => ApplyTimeOff::canAccess() && MyRecord::canAccess()),

                NavigationItem::make()
                    ->key('apply_overtime')
                    ->label(fn (): string => __('hrppn.nav.apply.overtime'))
                    ->icon('heroicon-o-bolt')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(4)
                    ->visible(fn (): bool => MyOvertimeResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_overtime_create')
                    ->label(fn (): string => __('hrppn.nav.apply.overtime_apply'))
                    ->parentItem('apply_overtime')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(1)
                    ->url(fn (): string => MyOvertimeResource::getUrl('create'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-overtimes.create'))
                    ->visible(fn (): bool => MyOvertimeResource::canShowInApplyMenu()),

                NavigationItem::make()
                    ->key('apply_overtime_index')
                    ->label(fn (): string => __('hrppn.nav.apply.overtime_list'))
                    ->parentItem('apply_overtime')
                    ->group(fn (): string => __('hrppn.nav.groups.apply'))
                    ->sort(2)
                    ->url(fn (): string => MyOvertimeResource::getUrl('index'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.my-overtimes.index'))
                    ->visible(fn (): bool => MyOvertimeResource::canShowInApplyMenu()),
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
                    ->registerNavigation(false),
            ])
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.view-mode-switcher'),
            )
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
                    ? view('filament.components.login-dust')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn (): View|string => (! Filament::auth()->check())
                    ? view('filament.components.login-locale-bar')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): View => view('filament.components.page-skeleton'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): View => view('filament.components.navigation-skeleton-script'),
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
