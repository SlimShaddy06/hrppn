@php
    $user = \Illuminate\Support\Facades\Auth::user();
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($user instanceof \App\Models\User && $user->canSwitchAccountViewMode())
    @php
        $inPersonalMode = $user->isInPersonalViewMode();
        $targetMode = $inPersonalMode ? 'admin' : 'ess';
    @endphp
    <form method="POST" action="{{ route('view-mode.switch', ['mode' => $targetMode]) }}" class="inline-flex items-center">
        @csrf
        @if ($tenant instanceof \App\Models\Branch)
            <input type="hidden" name="tenant" value="{{ $tenant->code }}" />
        @endif
        <button
            type="submit"
            @class([
                'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold shadow-2xs transition cursor-pointer',
                'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25' => $inPersonalMode,
                'border-primary-200 bg-primary-50/70 text-primary-700 hover:bg-primary-100 dark:border-primary-700/60 dark:bg-primary-950/50 dark:text-primary-300 dark:hover:bg-primary-900/60' => ! $inPersonalMode,
            ])
            title="{{ $inPersonalMode ? __('hrppn.view_mode.switch_to_admin_hint') : __('hrppn.view_mode.switch_to_personal_hint') }}"
        >
            <x-filament::icon
                :icon="$inPersonalMode ? 'heroicon-o-shield-check' : 'heroicon-o-user'"
                class="h-4 w-4 shrink-0"
            />
            <span class="hidden sm:inline">
                {{ $inPersonalMode ? __('hrppn.view_mode.switch_to_admin') : __('hrppn.view_mode.switch_to_personal') }}
            </span>
        </button>
    </form>
@endif
