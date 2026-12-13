<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocaleController extends Controller
{
    public function update(Request $request, string $locale): RedirectResponse
    {
        /** @var array<string, string> $supported */
        $supported = config('hrppn.locales', ['ms' => 'Bahasa Melayu', 'en' => 'English']);

        if (! array_key_exists($locale, $supported)) {
            abort(404);
        }

        $request->session()->put('locale', $locale);
        app()->setLocale($locale);

        $user = Auth::user();
        if ($user instanceof User) {
            $user->update(['locale' => $locale]);
        }

        return redirect()->back();
    }
}
