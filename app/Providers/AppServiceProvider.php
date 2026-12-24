<?php

declare(strict_types=1);

namespace App\Providers;

use App\Filament\Navigation\HrppnNavigationManager;
use App\Listeners\LogAuthenticationActivity;
use App\Models\Activity;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\RolePolicy;
use App\Support\BranchContext;
use App\Support\HrppnCache;
use Filament\Navigation\NavigationManager;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BranchContext::class, fn (): BranchContext => new BranchContext);
    }

    public function boot(): void
    {
        $this->app->scoped(NavigationManager::class, static fn (): HrppnNavigationManager => new HrppnNavigationManager);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);

        Gate::before(function (User $user, string $ability): ?bool {
            return $user->isSuperAdmin() ? true : null;
        });

        Password::defaults(function (): Password {
            $min = (int) config('hrppn.security.password_min_length', 10);

            return Password::min($min)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        Event::listen(Login::class, [LogAuthenticationActivity::class, 'handleLogin']);
        Event::listen(Logout::class, [LogAuthenticationActivity::class, 'handleLogout']);
        Event::listen(Failed::class, [LogAuthenticationActivity::class, 'handleFailed']);

        HrppnCache::registerModelInvalidators();

        Table::configureUsing(function (Table $table): void {
            $table
                ->loadingSkeleton()
                ->defaultPaginationPageOption(15)
                ->paginationPageOptions([10, 15, 25, 50]);
        });
    }
}
