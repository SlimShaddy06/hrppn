<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class LogAuthenticationActivity
{
    public function handleLogin(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $user->disableLogging();
        $user->forceFill([
            'last_login_at' => now(),
            'last_activity_at' => now(),
        ])->saveQuietly();
        $user->enableLogging();

        if (request()->hasSession()) {
            request()->session()->forget('hrppn_view_mode');
        }

        activity('auth')
            ->causedBy($user)
            ->performedOn($user)
            ->withProperties([
                'ip' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('user_logged_in');
    }

    public function handleLogout(Logout $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $user->disableLogging();
        $user->forceFill(['last_activity_at' => null])->saveQuietly();
        $user->enableLogging();

        activity('auth')
            ->causedBy($user)
            ->performedOn($user)
            ->withProperties([
                'ip' => request()->ip(),
            ])
            ->log('user_logged_out');
    }

    public function handleFailed(Failed $event): void
    {
        activity('auth')
            ->withProperties([
                'email' => $event->credentials['email'] ?? null,
                'ip' => request()->ip(),
            ])
            ->log('user_login_failed');
    }
}
