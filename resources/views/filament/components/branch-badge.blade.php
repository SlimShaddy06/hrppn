@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($tenant instanceof \App\Models\Branch)
    <div class="hidden items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 md:inline-flex dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        @if ($tenant->getFilamentAvatarUrl())
            <img
                src="{{ $tenant->getFilamentAvatarUrl() }}"
                alt="{{ __('hrppn.tenancy.branch_logo_alt') }}"
                class="h-4 w-4 rounded-full object-cover"
            />
        @endif
        <span>{{ $tenant->code }}</span>
        <span class="text-emerald-500 dark:text-emerald-400">•</span>
        <span class="max-w-48 truncate font-medium">{{ $tenant->name }}</span>
    </div>
@endif
