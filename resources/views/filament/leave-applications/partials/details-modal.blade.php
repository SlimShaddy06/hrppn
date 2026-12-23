@php
    $dateFormat = (string) config('hrppn.formatting.date', 'd/m/Y');
    $datesLabel = $application->start_date->isSameDay($application->end_date)
        ? $application->start_date->format($dateFormat)
        : $application->start_date->format($dateFormat).' – '.$application->end_date->format($dateFormat);
@endphp

<div class="space-y-5 text-sm">
    <div class="grid gap-4 sm:grid-cols-2">
        {{-- Applicant Info --}}
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 dark:border-gray-700 dark:bg-gray-800/50">
            <h3 class="mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ __('hrppn.resources.leave_application.modal.staff_info') }}
            </h3>
            <dl class="space-y-1.5 text-xs">
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.employee') }}</dt>
                    <dd class="font-semibold text-gray-900 dark:text-white">{{ $application->employee->full_name }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.staff_no') }}</dt>
                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $application->employment->staff_no }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.department') }}</dt>
                    <dd class="font-medium text-gray-800 dark:text-gray-200">{{ $application->employment->department?->localized_name ?? '-' }}</dd>
                </div>
            </dl>
        </div>

        {{-- Application Details --}}
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 dark:border-gray-700 dark:bg-gray-800/50">
            <h3 class="mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
                {{ __('hrppn.resources.leave_application.modal.application_info') }}
            </h3>
            <dl class="space-y-1.5 text-xs">
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</dt>
                    <dd class="font-semibold text-gray-900 dark:text-white">{{ $application->leaveType->localized_name }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.date_range') }}</dt>
                    <dd class="font-medium text-gray-800 dark:text-gray-200">
                        {{ $datesLabel }}
                        @if ($application->is_half_day)
                            ({{ $application->half_day_period?->getLabel() ?? '0.5' }})
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.days_count') }}</dt>
                    <dd class="font-semibold text-primary-600 dark:text-primary-400">{{ number_format($application->days_count, 1) }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.applied_at') }}</dt>
                    <dd class="text-gray-700 dark:text-gray-300">{{ $application->applied_at->timezone('Asia/Kuala_Lumpur')->format($dateFormat.' H:i') }}</dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- Reason & Decision --}}
    <div class="rounded-lg border border-gray-200 bg-white p-3.5 text-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-semibold text-gray-500 uppercase dark:text-gray-400">{{ __('hrppn.resources.leave_application.fields.reason') }}:</span>
                <span class="ml-1 text-gray-900 dark:text-white">{{ $application->reason }}</span>
            </div>
            <x-filament::badge :color="$application->status->getColor()">
                {{ $application->status->getLabel() }}
            </x-filament::badge>
        </div>

        @if ($application->reviewer || filled($application->decision_notes))
            <div class="mt-2.5 border-t border-gray-100 pt-2.5 text-gray-600 dark:border-gray-800 dark:text-gray-300">
                <span class="font-semibold text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.leave_application.modal.decision_info') }}:</span>
                @if ($application->reviewer)
                    <span class="ml-1 font-medium text-gray-800 dark:text-gray-200">{{ $application->reviewer->name }}</span>
                @endif
                @if ($application->reviewed_at)
                    <span class="text-gray-400">({{ $application->reviewed_at->timezone('Asia/Kuala_Lumpur')->format($dateFormat.' H:i') }})</span>
                @endif
                @if (filled($application->decision_notes))
                    <div class="mt-1 text-gray-700 dark:text-gray-200">{{ $application->decision_notes }}</div>
                @endif
            </div>
        @endif

        @if ($documentUrl)
            <div class="mt-2.5 border-t border-gray-100 pt-2.5 dark:border-gray-800">
                <a
                    href="{{ $documentUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 font-semibold text-primary-600 hover:underline dark:text-primary-400"
                >
                    <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
                    <span>{{ __('hrppn.resources.leave_application.actions.download_document') }}</span>
                </a>
            </div>
        @endif
    </div>

    {{-- Staff Leave Balances for Year --}}
    <div>
        <h3 class="mb-2.5 text-xs font-semibold tracking-wider text-gray-500 uppercase dark:text-gray-400">
            {{ __('hrppn.resources.leave_application.modal.balances_heading', ['year' => $year]) }}
        </h3>

        @if ($entitlements->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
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
                        @foreach ($entitlements as $ent)
                            @php
                                $isCurrentType = $ent->leave_type_id === $application->leave_type_id;
                                $isUnlimited = ! $ent->leaveType->is_paid && $ent->entitled_days <= 0;
                            @endphp
                            <tr @class([
                                'bg-primary-50/60 dark:bg-primary-950/30' => $isCurrentType,
                            ])>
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
</div>
