<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\BranchContext;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionTimeout
{
    private const SESSION_KEY = 'hrppn_last_activity_ts';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $timeoutMinutes = (int) app(SettingsService::class)->get(
            'security',
            'session_timeout_minutes',
            config('hrppn.security.session_timeout_minutes', 30),
            app(BranchContext::class)->id(),
        );

        if ($timeoutMinutes > 0) {
            $now = now()->timestamp;
            $lastActivity = $request->session()->get(self::SESSION_KEY);

            if (is_int($lastActivity) && ($now - $lastActivity) > ($timeoutMinutes * 60)) {
                activity('auth')
                    ->causedBy($user)
                    ->withProperties(['reason' => 'inactivity_timeout', 'ip' => $request->ip()])
                    ->log('session_expired');

                $user->disableLogging();
                $user->forceFill(['last_activity_at' => null])->saveQuietly();
                $user->enableLogging();

                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                Notification::make()
                    ->title(__('hrppn.auth.session_expired_title'))
                    ->body(__('hrppn.auth.session_expired_body'))
                    ->warning()
                    ->send();

                return redirect()->to(Filament::getLoginUrl() ?? '/admin/login');
            }

            $request->session()->put(self::SESSION_KEY, $now);

            if ($user->last_activity_at === null || $user->last_activity_at->diffInMinutes(now()) >= 5) {
                $user->disableLogging();
                $user->forceFill(['last_activity_at' => now()])->saveQuietly();
                $user->enableLogging();
            }
        }

        return $next($request);
    }
}
