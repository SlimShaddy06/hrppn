@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($tenant instanceof \App\Models\Branch)
    <div class="hidden items-center gap-2 rounded-full border border-primary-200 bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-800 md:inline-flex dark:border-primary-800 dark:bg-primary-950/60 dark:text-primary-200">
        @if ($tenant->getFilamentAvatarUrl())
            <img
                src="{{ $tenant->getFilamentAvatarUrl() }}"
                alt="{{ __('hrppn.tenancy.branch_logo_alt') }}"
                class="h-4 w-4 shrink-0 rounded-sm object-cover"
            />
        @endif
        <span>{{ $tenant->code }}</span>
        <span class="text-primary-500 dark:text-primary-400">•</span>
        <span class="max-w-48 truncate font-medium">{{ $tenant->name }}</span>
    </div>
@endif
