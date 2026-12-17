<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Support\MalaysianIcParser;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use SensitiveParameter;

class Login extends BaseLogin
{
    protected string $view = 'filament.pages.auth.login';

    protected Width|string|null $maxContentWidth = Width::FiveExtraLarge;

    public function hasLogo(): bool
    {
        return false;
    }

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

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('hrppn.auth.login_identifier_label'))
            ->placeholder(__('hrppn.auth.login_identifier_placeholder'))
            ->helperText(__('hrppn.auth.login_identifier_helper'))
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $identifier = trim((string) ($data['email'] ?? ''));

        return [
            'email' => $this->resolveLoginEmail($identifier),
            'password' => $data['password'] ?? '',
        ];
    }

    protected function resolveLoginEmail(string $identifier): string
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false) {
            $matchedEmail = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])
                ->value('email');

            return is_string($matchedEmail) && $matchedEmail !== '' ? $matchedEmail : $identifier;
        }

        $digits = MalaysianIcParser::normalize($identifier);
        if ($digits === '') {
            return '__invalid_login__@invalid.local';
        }

        $candidates = Employee::query()
            ->withoutGlobalScope('branch')
            ->where('ic_no_hash', MalaysianIcParser::hash($digits))
            ->whereNotNull('user_id')
            ->with('user')
            ->orderByDesc('id')
            ->get();

        $activeMatch = $candidates->first(
            fn (Employee $emp): bool => $emp->user instanceof User && $emp->user->is_active,
        );
        $fallbackMatch = $activeMatch ?? $candidates->first(
            fn (Employee $emp): bool => $emp->user instanceof User,
        );

        if ($fallbackMatch instanceof Employee && $fallbackMatch->user instanceof User) {
            return $fallbackMatch->user->email;
        }

        /** @var User|null $directUserMatch */
        $directUserMatch = User::query()
            ->where('ic_no_hash', MalaysianIcParser::hash($digits))
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->first();

        if ($directUserMatch !== null) {
            return $directUserMatch->email;
        }

        return '__invalid_login__@invalid.local';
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
