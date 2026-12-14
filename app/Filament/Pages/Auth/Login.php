<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Models\Branch;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;

class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();

        if ($response !== null) {
            $intended = session()->get('url.intended');
            $user = Filament::auth()->user();

            if (is_string($intended) && $user instanceof User) {
                $path = trim((string) parse_url($intended, PHP_URL_PATH), '/');
                $segments = explode('/', $path);

                if ($segments[0] === 'admin' && isset($segments[1]) && $segments[1] !== 'login') {
                    $branch = Branch::query()->where('code', $segments[1])->first();

                    if ($branch !== null && ! $user->canAccessTenant($branch)) {
                        session()->forget('url.intended');
                    }
                }
            }
        }

        return $response;
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('hrppn.auth.login_heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('hrppn.auth.login_subheading');
    }
}
