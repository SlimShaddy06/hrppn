<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

class Login extends BaseLogin
{
    public function getHeading(): string|Htmlable|null
    {
        return __('hrppn.auth.login_heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('hrppn.auth.login_subheading');
    }
}
