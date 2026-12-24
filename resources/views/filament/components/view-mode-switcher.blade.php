@php
    $user = \Illuminate\Support\Facades\Auth::user();
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($user instanceof \App\Models\User && $user->canSwitchAccountViewMode())
    @php
        $inPersonalMode = $user->isInPersonalViewMode();
        $targetMode = $inPersonalMode ? 'admin' : 'ess';
        $label = $inPersonalMode
            ? __('hrppn.view_mode.switch_to_admin')
            : __('hrppn.view_mode.switch_to_personal');
    @endphp
    <form
        method="POST"
        action="{{ route('view-mode.switch', ['mode' => $targetMode]) }}"
        class="inline-flex shrink-0 items-center"
        style="display: inline-flex; align-items: center; flex-shrink: 0;"
    >
        @csrf
        @if ($tenant instanceof \App\Models\Branch)
            <input type="hidden" name="tenant" value="{{ $tenant->code }}" />
        @endif
        <button
            type="submit"
            @class([
                'inline-flex shrink-0 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold shadow-2xs transition cursor-pointer whitespace-nowrap',
                'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25' => $inPersonalMode,
                'border-primary-300 bg-primary-50 text-primary-700 hover:bg-primary-100 dark:border-primary-700/60 dark:bg-primary-950/50 dark:text-primary-300 dark:hover:bg-primary-900/60' => ! $inPersonalMode,
            ])
            style="display: inline-flex; align-items: center; gap: 0.375rem; padding: 0.375rem 0.75rem; border-radius: 0.5rem; font-size: 0.75rem; line-height: 1rem; font-weight: 600; white-space: nowrap; flex-shrink: 0;"
            title="{{ $inPersonalMode ? __('hrppn.view_mode.switch_to_admin_hint') : __('hrppn.view_mode.switch_to_personal_hint') }}"
            aria-label="{{ $label }}"
        >
            <x-filament::icon
                :icon="$inPersonalMode ? 'heroicon-o-shield-check' : 'heroicon-o-user'"
                class="h-4 w-4 shrink-0"
                style="width: 1rem; height: 1rem; flex-shrink: 0;"
            />
            <span style="display: inline; white-space: nowrap;">
                {{ $label }}
            </span>
        </button>
    </form>
@endif
