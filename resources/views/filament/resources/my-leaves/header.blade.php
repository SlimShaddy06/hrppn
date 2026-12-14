<div>
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="fi-header-heading text-2xl font-bold tracking-tight text-[#343a40] dark:text-white">
            {{ $heading }}
        </h1>
        <div class="flex items-center gap-2">
            @foreach ($actions as $action)
                {{ $action }}
            @endforeach
        </div>
    </div>

    <div class="mb-6 rounded-md border border-[#dfe4f1] bg-white p-4 dark:border-white/10 dark:bg-[#202530]">
        <div class="mb-3 text-xs font-bold uppercase tracking-wide text-[#092963] dark:text-slate-300">
            {{ __('hrppn.resources.my_leave.balances_title') }} ({{ now()->year }})
        </div>

        @if ($entitlements->isNotEmpty())
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($entitlements as $entitlement)
                    @if ($entitlement->entitled_days > 0 || $entitlement->used_days > 0 || $entitlement->pending_days > 0)
                        <div class="rounded border border-[#dfe4f1] bg-[#f8f9fc] p-3 dark:border-white/10 dark:bg-white/5">
                            <div class="truncate text-xs font-semibold text-slate-600 dark:text-slate-300">
                                {{ $entitlement->leaveType->localized_name }}
                            </div>
                            <div class="mt-1 flex items-baseline gap-1.5">
                                <span class="text-xl font-extrabold text-[#0665d0] tabular-nums dark:text-sky-400">
                                    {{ number_format($entitlement->available_days, 1) }}
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                    / {{ number_format($entitlement->entitled_days + $entitlement->carried_forward_days + $entitlement->adjusted_days, 1) }} {{ __('hrppn.dashboard.days_unit') }}
                                </span>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-500 dark:text-slate-400">
                {{ __('hrppn.resources.my_leave.no_balances') }}
            </p>
        @endif
    </div>
</div>
