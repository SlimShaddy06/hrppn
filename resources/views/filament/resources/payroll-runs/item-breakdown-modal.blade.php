@php
    /** @var \App\Models\PayrollItem $item */
    $earnings = $item->lines->where('type', \App\Enums\PayrollLineType::Earning);
    $deductions = $item->lines->where('type', \App\Enums\PayrollLineType::Deduction);
    $employer = $item->lines->where('type', \App\Enums\PayrollLineType::Employer);
@endphp

<div class="space-y-4 text-sm">
    <div class="grid grid-cols-2 gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60 sm:grid-cols-4">
        <div>
            <div class="text-gray-500">{{ __('hrppn.relations.payroll_items.staff_no') }}</div>
            <div class="font-semibold">{{ $item->staff_no }}</div>
        </div>
        <div>
            <div class="text-gray-500">{{ __('hrppn.relations.payroll_items.employee_name') }}</div>
            <div class="font-semibold">{{ $item->employee_name }}</div>
        </div>
        <div>
            <div class="text-gray-500">{{ __('hrppn.resources.employment.fields.department') }}</div>
            <div class="font-semibold">{{ $item->department_name ?? '-' }}</div>
        </div>
        <div>
            <div class="text-gray-500">{{ __('hrppn.relations.payroll_items.net_pay') }}</div>
            <div class="text-sm font-bold text-emerald-700 dark:text-emerald-400">{{ \App\Support\MoneyHelper::formatCents($item->net_salary_sen) }}</div>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <h4 class="mb-2 font-semibold text-emerald-700 dark:text-emerald-400">
                {{ __('hrppn.enums.payroll_line_type.earning') }}
            </h4>
            <table class="w-full text-xs">
                <tbody>
                    @forelse ($earnings as $line)
                        <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                            <td class="py-1.5 pr-2">{{ app()->getLocale() === 'en' ? $line->label_en : $line->label_ms }}</td>
                            <td class="py-1.5 text-right font-medium">{{ \App\Support\MoneyHelper::formatCents($line->amount_sen) }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-1.5 text-gray-500">-</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t border-gray-200 font-bold dark:border-gray-700">
                        <td class="pt-2">{{ __('hrppn.relations.payroll_items.gross_pay') }}</td>
                        <td class="pt-2 text-right">{{ \App\Support\MoneyHelper::formatCents($item->gross_salary_sen) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <h4 class="mb-2 font-semibold text-rose-700 dark:text-rose-400">
                {{ __('hrppn.enums.payroll_line_type.deduction') }}
            </h4>
            <table class="w-full text-xs">
                <tbody>
                    @forelse ($deductions as $line)
                        <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                            <td class="py-1.5 pr-2">{{ app()->getLocale() === 'en' ? $line->label_en : $line->label_ms }}</td>
                            <td class="py-1.5 text-right font-medium">{{ \App\Support\MoneyHelper::formatCents($line->amount_sen) }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-1.5 text-gray-500">-</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t border-gray-200 font-bold dark:border-gray-700">
                        <td class="pt-2">{{ __('hrppn.relations.payroll_items.total_deductions') }}</td>
                        <td class="pt-2 text-right">{{ \App\Support\MoneyHelper::formatCents($item->total_deductions_sen) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    @if ($employer->isNotEmpty())
        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <h4 class="mb-2 font-semibold text-sky-700 dark:text-sky-400">
                {{ __('hrppn.enums.payroll_line_type.employer') }}
            </h4>
            <div class="flex flex-wrap gap-4 text-xs">
                @foreach ($employer as $line)
                    <div>
                        <span class="text-gray-500">{{ app()->getLocale() === 'en' ? $line->label_en : $line->label_ms }}:</span>
                        <span class="font-semibold">{{ \App\Support\MoneyHelper::formatCents($line->amount_sen) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($item->notes)
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-xs text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300">
            <strong>{{ __('hrppn.common.notes') }}:</strong> {{ $item->notes }}
        </div>
    @endif
</div>
