@props([
    'entitlements',
    'year' => (int) now()->year,
    'compact' => false,
])

@php
    $annualEntitlements = $entitlements
        ->filter(fn ($entitlement): bool => $entitlement->leaveType?->code === 'AL')
        ->values();
@endphp

<div @class([
    'rounded-md border border-[#dfe4f1] bg-white p-4 dark:border-white/10 dark:bg-[#202530]',
    'mb-6' => ! $compact,
])>
    <div class="mb-3 text-xs font-bold uppercase tracking-wide text-[#092963] dark:text-slate-300">
        {{ __('hrppn.resources.my_leave.balances_title') }} ({{ $year }})
    </div>

    @if ($annualEntitlements->isNotEmpty())
        <div class="grid grid-cols-1 gap-3 sm:max-w-sm">
            @foreach ($annualEntitlements as $entitlement)
                @php
                    $totalDays = $entitlement->entitled_days + $entitlement->carried_forward_days + $entitlement->adjusted_days;
                    $availableDays = $entitlement->available_days;
                @endphp
                <div class="rounded border border-[#dfe4f1] bg-[#f8f9fc] p-3 dark:border-white/10 dark:bg-white/5">
                    <div class="truncate text-xs font-semibold text-slate-600 dark:text-slate-300">
                        {{ $entitlement->leaveType->localized_name }}
                    </div>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span @class([
                            'text-xl font-extrabold tabular-nums',
                            'text-[#0665d0] dark:text-sky-400' => $availableDays > 0,
                            'text-danger-600 dark:text-danger-400' => $availableDays <= 0,
                        ])>
                            {{ number_format($availableDays, 1) }}
                        </span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400">
                            / {{ number_format($totalDays, 1) }} {{ __('hrppn.dashboard.days_unit') }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-xs text-slate-500 dark:text-slate-400">
            {{ __('hrppn.resources.my_leave.no_balances') }}
        </p>
    @endif
</div>
