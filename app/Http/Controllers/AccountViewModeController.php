<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Models\Branch;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountViewModeController extends Controller
{
    public function update(Request $request, string $mode): RedirectResponse
    {
        if (! in_array($mode, ['admin', 'ess'], true)) {
            abort(404);
        }

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        if (! $user->canSwitchAccountViewMode()) {
            $request->session()->forget('hrppn_view_mode');
            abort(403);
        }

        $request->session()->put('hrppn_view_mode', $mode);

        $tenantCode = $request->input('tenant');
        $tenant = is_string($tenantCode) && $tenantCode !== ''
            ? Branch::query()->where('code', $tenantCode)->first()
            : null;

        if (! $tenant instanceof Branch || ! $user->canAccessTenant($tenant)) {
            $panel = Filament::getPanel('admin');
            $defaultTenant = $user->getDefaultTenant($panel);
            $tenant = $defaultTenant instanceof Branch ? $defaultTenant : null;
        }

        if ($tenant instanceof Branch) {
            return redirect()->to(Dashboard::getUrl(parameters: ['tenant' => $tenant], panel: 'admin'));
        }

        return redirect()->to('/admin');
    }
}
