<div class="space-y-4 text-sm">
    @if ($variance['previous_run'] === null)
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
            {{ __('hrppn.resources.payroll_run.variance.no_previous_run') }}
        </div>
    @else
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
            {{ __('hrppn.resources.payroll_run.variance.comparing_against', ['period' => $variance['previous_run']->period_label]) }}
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <div class="text-xs text-gray-500">{{ __('hrppn.resources.payroll_run.variance.headcount_diff') }}</div>
                <div class="mt-1 text-base font-semibold">
                    {{ $variance['summary']['headcount_diff'] >= 0 ? '+' : '' }}{{ $variance['summary']['headcount_diff'] }}
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <div class="text-xs text-gray-500">{{ __('hrppn.resources.payroll_run.variance.gross_diff') }}</div>
                <div class="mt-1 text-base font-semibold">
                    {{ ($variance['summary']['gross_diff_sen'] >= 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($variance['summary']['gross_diff_sen'])) }}
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <div class="text-xs text-gray-500">{{ __('hrppn.resources.payroll_run.variance.deductions_diff') }}</div>
                <div class="mt-1 text-base font-semibold">
                    {{ ($variance['summary']['deductions_diff_sen'] >= 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($variance['summary']['deductions_diff_sen'])) }}
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                <div class="text-xs text-gray-500">{{ __('hrppn.resources.payroll_run.variance.net_diff') }}</div>
                <div class="mt-1 text-base font-semibold">
                    {{ ($variance['summary']['net_diff_sen'] >= 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($variance['summary']['net_diff_sen'])) }}
                </div>
            </div>
        </div>

        @if (count($variance['new_joiners']) > 0)
            <div>
                <h4 class="mb-1 font-semibold">{{ __('hrppn.resources.payroll_run.variance.new_joiners') }} ({{ count($variance['new_joiners']) }})</h4>
                <ul class="list-disc pl-5">
                    @foreach ($variance['new_joiners'] as $entry)
                        <li>{{ $entry['staff_no'] }} — {{ $entry['employee_name'] }} ({{ \App\Support\MoneyHelper::formatCents($entry['net_sen']) }})</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (count($variance['leavers']) > 0)
            <div>
                <h4 class="mb-1 font-semibold">{{ __('hrppn.resources.payroll_run.variance.leavers') }} ({{ count($variance['leavers']) }})</h4>
                <ul class="list-disc pl-5">
                    @foreach ($variance['leavers'] as $entry)
                        <li>{{ $entry['staff_no'] }} — {{ $entry['employee_name'] }} ({{ \App\Support\MoneyHelper::formatCents($entry['previous_net_sen']) }})</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (count($variance['changed_items']) > 0)
            <div>
                <h4 class="mb-2 font-semibold">{{ __('hrppn.resources.payroll_run.variance.changed_items') }}</h4>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b dark:border-gray-700">
                                <th class="py-1.5 pr-3">{{ __('hrppn.relations.payroll_items.staff_no') }}</th>
                                <th class="py-1.5 pr-3">{{ __('hrppn.relations.payroll_items.employee_name') }}</th>
                                <th class="py-1.5 pr-3 text-right">{{ __('hrppn.resources.payroll_run.variance.previous_net') }}</th>
                                <th class="py-1.5 pr-3 text-right">{{ __('hrppn.resources.payroll_run.variance.current_net') }}</th>
                                <th class="py-1.5 pr-3 text-right">{{ __('hrppn.resources.payroll_run.variance.difference') }}</th>
                                <th class="py-1.5">{{ __('hrppn.resources.payroll_run.variance.reasons') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($variance['changed_items'] as $row)
                                <tr class="border-b align-top dark:border-gray-800">
                                    <td class="py-1.5 pr-3 font-medium">{{ $row['staff_no'] }}</td>
                                    <td class="py-1.5 pr-3">{{ $row['employee_name'] }}</td>
                                    <td class="py-1.5 pr-3 text-right whitespace-nowrap">{{ \App\Support\MoneyHelper::formatCents($row['previous_net_sen']) }}</td>
                                    <td class="py-1.5 pr-3 text-right whitespace-nowrap">{{ \App\Support\MoneyHelper::formatCents($row['current_net_sen']) }}</td>
                                    <td class="py-1.5 pr-3 text-right whitespace-nowrap font-semibold {{ $row['diff_sen'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                        {{ ($row['diff_sen'] >= 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($row['diff_sen'])) }}
                                    </td>
                                    <td class="py-1.5">
                                        @if (! empty($row['reasons']))
                                            <div class="flex flex-wrap gap-1">
                                                @foreach ($row['reasons'] as $reason)
                                                    <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $reason }}</span>
                                                @endforeach
                                            </div>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
