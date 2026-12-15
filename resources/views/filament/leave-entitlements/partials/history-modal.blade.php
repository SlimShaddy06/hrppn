<div class="space-y-5 text-sm">
    {{-- Balance Breakdown Cards --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_entitlement.fields.entitled_days') }}</div>
            <div class="mt-0.5 text-base font-bold text-gray-900 dark:text-white">{{ number_format($entitlement->entitled_days, 1) }}</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_entitlement.fields.carried_forward_days') }}</div>
            <div class="mt-0.5 text-base font-bold text-gray-900 dark:text-white">{{ number_format($entitlement->carried_forward_days, 1) }}</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_entitlement.fields.adjusted_days') }}</div>
            <div class="mt-0.5 text-base font-bold text-gray-900 dark:text-white">{{ number_format($entitlement->adjusted_days, 1) }}</div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_entitlement.fields.used_days') }}</div>
            <div class="mt-0.5 text-base font-bold text-gray-900 dark:text-white">{{ number_format($entitlement->used_days, 1) }}</div>
        </div>
        <div class="col-span-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 sm:col-span-1 dark:border-emerald-500/30 dark:bg-emerald-950/40">
            <div class="text-xs text-emerald-700 dark:text-emerald-300">{{ __('hrppn.resources.leave_entitlement.fields.available_days') }}</div>
            <div class="mt-0.5 text-base font-bold text-emerald-700 dark:text-emerald-300">{{ number_format($entitlement->available_days, 1) }}</div>
        </div>
    </div>

    {{-- Leave Applications List --}}
    <div>
        <h3 class="mb-2.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
            {{ __('hrppn.resources.leave_entitlement.history.applications_heading', ['year' => $entitlement->year]) }}
        </h3>

        @if ($applications->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                {{ __('hrppn.resources.leave_entitlement.history.no_applications') }}
            </div>
        @else
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-2">{{ __('hrppn.resources.leave_entitlement.history.dates') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_application.fields.days_count') }}</th>
                            <th class="px-3 py-2">{{ __('hrppn.resources.leave_entitlement.history.reason') }}</th>
                            <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                        @foreach ($applications as $app)
                            <tr>
                                <td class="px-3 py-2.5 whitespace-nowrap font-medium text-gray-900 dark:text-white">
                                    @if ($app->start_date->isSameDay($app->end_date))
                                        {{ $app->start_date->format('d/m/Y') }}
                                    @else
                                        {{ $app->start_date->format('d/m/Y') }} – {{ $app->end_date->format('d/m/Y') }}
                                    @endif
                                    @if ($app->is_half_day)
                                        <span class="ml-1 rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">
                                            {{ $app->half_day_period?->getLabel() ?? '0.5' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-center font-semibold text-gray-900 dark:text-white">
                                    {{ number_format($app->days_count, 1) }}
                                </td>
                                <td class="px-3 py-2.5 text-gray-700 dark:text-gray-200">
                                    <div>{{ $app->reason }}</div>
                                    @if ($app->decision_notes && $app->decision_notes !== $app->reason)
                                        <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $app->decision_notes }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <x-filament::badge :color="$app->status->getColor()">
                                        {{ $app->status->getLabel() }}
                                    </x-filament::badge>
                                    @if ($app->reviewer)
                                        <div class="mt-0.5 text-[10px] text-gray-500 dark:text-gray-400">
                                            {{ $app->reviewer->name }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Balance Adjustments List (Replacement Leave / Manual Adjustments) --}}
    @if ($adjustments->isNotEmpty())
        <div>
            <h3 class="mb-2.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ __('hrppn.resources.leave_entitlement.history.adjustments_heading') }}
            </h3>
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-2">{{ __('hrppn.common.created_at') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_entitlement.fields.adjusted_days') }}</th>
                            <th class="px-3 py-2">{{ __('hrppn.resources.leave_entitlement.history.reason') }}</th>
                            <th class="px-3 py-2">{{ __('hrppn.resources.leave_entitlement.history.recorded_by') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                        @foreach ($adjustments as $adj)
                            <tr>
                                <td class="px-3 py-2 whitespace-nowrap text-gray-600 dark:text-gray-300">
                                    {{ $adj->created_at?->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-3 py-2 text-center font-semibold {{ $adj->adjusted_days >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    {{ $adj->adjusted_days >= 0 ? '+'.number_format($adj->adjusted_days, 1) : number_format($adj->adjusted_days, 1) }}
                                </td>
                                <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $adj->reason }}</td>
                                <td class="px-3 py-2 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                    {{ $adj->adjuster?->name ?? '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
