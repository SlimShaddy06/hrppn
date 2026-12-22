@php
    $tenant = \Filament\Facades\Filament::getTenant();
@endphp

<div class="flex items-center gap-2.5 text-current">
    <img
        src="{{ asset('images/peladang-logo.png') }}"
        alt="{{ __('hrppn.app.name') }}"
        class="h-10 w-auto shrink-0 object-contain drop-shadow-xs"
    />
    <div class="flex flex-col leading-tight">
        <span class="text-sm font-bold tracking-wide text-current">{{ __('hrppn.app.name') }}</span>
        <span class="text-[10px] font-medium opacity-75">{{ $tenant instanceof \App\Models\Branch ? $tenant->name : __('hrppn.tenancy.active_branch') }}</span>
    </div>
</div>
