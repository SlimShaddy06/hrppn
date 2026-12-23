@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

@if ($tenant instanceof \App\Models\Branch)
    @php
        $logoUrl = $tenant->getFilamentAvatarUrl();
        $isPpn = $tenant->type === \App\Enums\BranchType::PPN;
    @endphp
    <div
        class="hidden items-center gap-2.5 rounded-lg border border-primary-200/90 bg-gradient-to-r from-primary-50/80 via-white to-white px-2.5 py-1.5 shadow-xs sm:inline-flex dark:border-primary-800/70 dark:from-primary-950/50 dark:via-slate-900 dark:to-slate-900"
        title="{{ $tenant->code }} — {{ $tenant->name }}"
    >
        <div class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-md border border-slate-200/80 bg-white shadow-xs dark:border-white/10 dark:bg-slate-800">
            @if ($logoUrl)
                <img
                    src="{{ $logoUrl }}"
                    alt="{{ __('hrppn.tenancy.branch_logo_alt') }}"
                    class="h-full w-full object-contain p-0.5"
                />
            @else
                <x-filament::icon
                    icon="heroicon-o-building-office-2"
                    class="h-4 w-4 text-primary-600 dark:text-primary-400"
                />
            @endif
        </div>

        <span @class([
            'inline-flex shrink-0 items-center rounded-md px-2 py-0.5 text-[11px] font-bold tracking-wider uppercase',
            'bg-primary-600 text-white' => $isPpn,
            'bg-emerald-600 text-white' => ! $isPpn,
        ])>
            {{ $tenant->code }}
        </span>

        <div class="hidden h-5 w-px shrink-0 bg-slate-200 md:block dark:bg-white/10"></div>

        <div class="hidden min-w-0 flex-col leading-tight md:flex">
            <span class="text-[10px] font-semibold tracking-wider text-slate-400 uppercase dark:text-slate-400">
                {{ __('hrppn.tenancy.active_branch') }}
            </span>
            <span class="max-w-[16rem] truncate text-xs font-semibold text-slate-800 lg:max-w-[22rem] dark:text-slate-100">
                {{ $tenant->name }}
            </span>
        </div>
    </div>
@endif
