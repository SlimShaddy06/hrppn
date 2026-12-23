<div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
    <table class="w-full text-left text-xs">
        <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            <tr>
                @if ($showYearColumn)
                    <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.history_modal.year_col') }}</th>
                @endif
                <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.date_range') }}</th>
                <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                <th class="px-3 py-2 text-center">{{ __('hrppn.resources.leave_application.fields.days_count') }}</th>
                <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.reason') }}</th>
                <th class="px-3 py-2">{{ __('hrppn.resources.leave_application.fields.status') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
            @foreach ($applications as $app)
                @php
                    $datesLabel = $app->start_date->isSameDay($app->end_date)
                        ? $app->start_date->format($dateFormat)
                        : $app->start_date->format($dateFormat).' – '.$app->end_date->format($dateFormat);
                @endphp
                <tr>
                    @if ($showYearColumn)
                        <td class="px-3 py-2 font-semibold text-gray-700 dark:text-gray-300">
                            {{ $app->start_date->year }}
                        </td>
                    @endif
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-white">
                        <div>{{ $datesLabel }}</div>
                        @if ($app->is_half_day)
                            <span class="mt-0.5 inline-block rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">
                                {{ $app->half_day_period?->getLabel() ?? '0.5' }}
                            </span>
                        @endif
                    </td>
                    <td class="px-3 py-2 text-gray-800 dark:text-gray-200">
                        {{ $app->leaveType->localized_name }}
                    </td>
                    <td class="px-3 py-2 text-center font-semibold text-gray-900 dark:text-white">
                        {{ number_format($app->days_count, 1) }}
                    </td>
                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">
                        <div>{{ $app->reason }}</div>
                        @if (filled($app->decision_notes))
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                {{ $app->decision_notes }}
                            </div>
                        @endif
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">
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
