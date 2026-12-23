@php
    $dateFormat = (string) config('hrppn.formatting.date', 'd/m/Y');
    $selectedDefaultYear = (string) $defaultYear;
@endphp

<div
    x-data="{ activeYear: '{{ $selectedDefaultYear }}' }"
    class="space-y-5 text-sm"
>
    {{-- Staff Summary & Year Selector --}}
    <div class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700 dark:bg-gray-800/50">
        <div class="text-xs">
            <div class="font-bold text-gray-900 dark:text-white">{{ $employment->employee->full_name }}</div>
            <div class="mt-0.5 text-gray-500 dark:text-gray-400">
                {{ $employment->staff_no }}
                @if ($employment->department)
                    · {{ $employment->department->localized_name }}
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <span class="mr-1 text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                {{ __('hrppn.resources.leave_application.history_modal.year_label') }}
            </span>

            @foreach ($years as $yearItem)
                @php
                    $yearStr = (string) $yearItem;
                    $yearAppCount = ($applicationsByYear[$yearItem] ?? collect())->count();
                @endphp
                <button
                    type="button"
                    x-on:click="activeYear = '{{ $yearStr }}'"
                    x-bind:class="activeYear === '{{ $yearStr }}'
                        ? 'bg-primary-600 text-white border-primary-600 shadow-xs'
                        : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-300 dark:border-gray-700 dark:hover:bg-gray-800'"
                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold transition-colors cursor-pointer"
                >
                    <span>{{ $yearStr }}</span>
                    <span
                        x-bind:class="activeYear === '{{ $yearStr }}'
                            ? 'bg-white/20 text-white'
                            : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'"
                        class="rounded px-1.5 py-0.2 text-[10px] font-bold"
                    >
                        {{ $yearAppCount }}
                    </span>
                </button>
            @endforeach

            <button
                type="button"
                x-on:click="activeYear = 'all'"
                x-bind:class="activeYear === 'all'
                    ? 'bg-primary-600 text-white border-primary-600 shadow-xs'
                    : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-300 dark:border-gray-700 dark:hover:bg-gray-800'"
                class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold transition-colors cursor-pointer"
            >
                <span>{{ __('hrppn.resources.leave_application.history_modal.all_years') }}</span>
                <span
                    x-bind:class="activeYear === 'all'
                        ? 'bg-white/20 text-white'
                        : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'"
                    class="rounded px-1.5 py-0.2 text-[10px] font-bold"
                >
                    {{ $allApplications->count() }}
                </span>
            </button>
        </div>
    </div>

    {{-- Per-Year Panels --}}
    @foreach ($years as $yearItem)
        @php
            $yearStr = (string) $yearItem;
            $yearEntitlements = $entitlementsByYear[$yearItem] ?? collect();
            $yearApplications = $applicationsByYear[$yearItem] ?? collect();
            $approvedDaysForYear = (float) $yearApplications
                ->where('status', \App\Enums\LeaveStatus::Approved)
                ->sum('days_count');
        @endphp

        <div x-show="activeYear === '{{ $yearStr }}'" x-cloak class="space-y-4">
            {{-- Year Balances --}}
            <div>
                <h3 class="mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                    {{ __('hrppn.resources.leave_application.history_modal.balances_title', ['year' => $yearStr]) }}
                </h3>

                @if ($yearEntitlements->isEmpty())
                    <div class="rounded-lg border border-dashed border-gray-200 p-3 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        {{ __('hrppn.resources.leave_application.modal.no_balances') }}
                    </div>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                <tr>
                                    <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.entitled_days') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.carried_forward_days') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.adjusted_days') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.used_days') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.pending_days') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.available_days') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                                @foreach ($yearEntitlements as $ent)
                                    @php
                                        $isUnlimited = ! $ent->leaveType->is_paid && $ent->entitled_days <= 0;
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">
                                            {{ $ent->leaveType->localized_name }}
                                        </td>
                                        <td class="px-3 py-2 text-center text-gray-600 dark:text-gray-300">{{ number_format($ent->entitled_days, 1) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-600 dark:text-gray-300">{{ number_format($ent->carried_forward_days, 1) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-600 dark:text-gray-300">{{ number_format($ent->adjusted_days, 1) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-600 dark:text-gray-300">{{ number_format($ent->used_days, 1) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-600 dark:text-gray-300">{{ number_format($ent->pending_days, 1) }}</td>
                                        <td class="px-3 py-2 text-center font-bold">
                                            @if ($isUnlimited)
                                                <span class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.balance_unlimited') }}</span>
                                            @else
                                                <span @class([
                                                    'text-emerald-600 dark:text-emerald-400' => $ent->available_days > 0,
                                                    'text-amber-600 dark:text-amber-400' => $ent->available_days == 0.0,
                                                    'text-rose-600 dark:text-rose-400' => $ent->available_days < 0,
                                                ])>
                                                    {{ number_format($ent->available_days, 1) }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Year Applications --}}
            <div>
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                        {{ __('hrppn.resources.leave_application.history_modal.applications_title', ['year' => $yearStr]) }}
                    </h3>
                    <span class="rounded bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                        {{ __('hrppn.resources.leave_application.history_modal.approved_days_summary', ['days' => number_format($approvedDaysForYear, 1)]) }}
                    </span>
                </div>

                @if ($yearApplications->isEmpty())
                    <div class="rounded-lg border border-dashed border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        {{ __('hrppn.resources.leave_application.history_modal.no_applications') }}
                    </div>
                @else
                    @include('filament.leave-applications.partials.history-applications-table', [
                        'applications' => $yearApplications,
                        'showYearColumn' => false,
                        'dateFormat' => $dateFormat,
                    ])
                @endif
            </div>
        </div>
    @endforeach

    {{-- All Years Panel --}}
    <div x-show="activeYear === 'all'" x-cloak class="space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ __('hrppn.resources.leave_application.history_modal.all_applications_title') }}
            </h3>
            <span class="rounded bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                {{ __('hrppn.resources.leave_application.history_modal.approved_days_summary', [
                    'days' => number_format((float) $allApplications->where('status', \App\Enums\LeaveStatus::Approved)->sum('days_count'), 1),
                ]) }}
            </span>
        </div>

        @if ($allApplications->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                {{ __('hrppn.resources.leave_application.history_modal.no_applications') }}
            </div>
        @else
            @include('filament.leave-applications.partials.history-applications-table', [
                'applications' => $allApplications,
                'showYearColumn' => true,
                'dateFormat' => $dateFormat,
            ])
        @endif
    </div>
</div>
