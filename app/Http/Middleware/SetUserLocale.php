<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<string, string> $supportedLocales */
        $supportedLocales = config('hrppn.locales', ['ms' => 'Bahasa Melayu', 'en' => 'English']);

        $user = Auth::user();
        $locale = ($user instanceof User ? $user->locale : null)
            ?? $request->session()->get('locale')
            ?? config('app.locale', 'ms');

        if (! is_string($locale) || ! array_key_exists($locale, $supportedLocales)) {
            $locale = 'ms';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
