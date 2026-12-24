@php
    /** @var \App\Models\PayrollRun $run */
    $run = $this->record;
    $preflight = $this->getPreflightSummary();
    $varianceSummary = $this->getVarianceDeltaSummary();
    $steps = [
        'draft' => __('hrppn.enums.payroll_status.draft'),
        'computed' => __('hrppn.enums.payroll_status.computed'),
        'approved' => __('hrppn.enums.payroll_status.approved'),
        'locked' => __('hrppn.enums.payroll_status.locked'),
    ];
    $statusOrder = ['draft' => 0, 'computed' => 1, 'approved' => 2, 'locked' => 3];
    $currentStepIdx = $statusOrder[$run->status->value] ?? 0;
@endphp

<div class="mb-6 space-y-4">
    {{-- Workflow Stepper --}}
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($steps as $stepKey => $stepLabel)
                    @php
                        $idx = $statusOrder[$stepKey];
                        $isDone = $idx < $currentStepIdx;
                        $isCurrent = $idx === $currentStepIdx;
                    @endphp
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold
                            {{ $isCurrent ? 'bg-primary-600 text-white ring-4 ring-primary-100 dark:ring-primary-900/50' : ($isDone ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400') }}">
                            @if ($isDone)
                                ✓
                            @else
                                {{ $idx + 1 }}
                            @endif
                        </span>
                        <span class="text-xs font-semibold {{ $isCurrent ? 'text-primary-700 dark:text-primary-400' : ($isDone ? 'text-emerald-700 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400') }}">
                            {{ $stepLabel }}
                        </span>
                        @if (! $loop->last)
                            <span class="mx-1 text-gray-300 dark:text-gray-700">→</span>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                <x-filament::badge :color="$run->run_type->getColor()">
                    {{ $run->run_type->getLabel() }}
                </x-filament::badge>
                <span>
                    {{ __('hrppn.resources.payroll_run.fields.pay_date') }}:
                    <strong class="text-gray-800 dark:text-gray-200">{{ $run->pay_date->format(config('hrppn.formatting.date', 'd/m/Y')) }}</strong>
                </span>
                @if ($run->computed_at)
                    <span>
                        • {{ __('hrppn.resources.payroll_run.fields.computed_at') }}:
                        {{ $run->computed_at->format('d/m/Y H:i') }}
                    </span>
                @endif
            </div>
        </div>

        @if ($run->unlock_reason)
            <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300">
                <strong>{{ __('hrppn.resources.payroll_run.overview.reopened_notice') }}:</strong>
                {{ $run->unlock_reason }}
                @if ($run->unlocked_at)
                    <span class="opacity-75">({{ $run->unlocked_at->format('d/m/Y H:i') }})</span>
                @endif
            </div>
        @endif
    </div>

    {{-- Summary KPI Cards --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.payroll_run.fields.headcount') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ number_format($run->total_employees) }}</div>
            @if ($varianceSummary !== null && $varianceSummary['headcount_diff'] !== 0)
                <div class="mt-0.5 text-xs font-medium {{ $varianceSummary['headcount_diff'] > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                    {{ $varianceSummary['headcount_diff'] > 0 ? '+' : '' }}{{ $varianceSummary['headcount_diff'] }} {{ __('hrppn.resources.payroll_run.overview.vs_last_month') }}
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.payroll_run.fields.total_gross') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ \App\Support\MoneyHelper::formatCents($run->total_gross_sen) }}</div>
            @if ($varianceSummary !== null && $varianceSummary['gross_diff_sen'] !== 0)
                <div class="mt-0.5 text-xs font-medium {{ $varianceSummary['gross_diff_sen'] > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                    {{ ($varianceSummary['gross_diff_sen'] > 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($varianceSummary['gross_diff_sen'])) }}
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.payroll_run.fields.total_deductions') }}</div>
            <div class="mt-1 text-xl font-bold text-amber-700 dark:text-amber-400">{{ \App\Support\MoneyHelper::formatCents($run->total_deductions_sen) }}</div>
            @if ($varianceSummary !== null && $varianceSummary['deductions_diff_sen'] !== 0)
                <div class="mt-0.5 text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ ($varianceSummary['deductions_diff_sen'] > 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($varianceSummary['deductions_diff_sen'])) }}
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 shadow-sm dark:border-emerald-800/50 dark:bg-emerald-950/30">
            <div class="text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ __('hrppn.resources.payroll_run.fields.total_net') }}</div>
            <div class="mt-1 text-xl font-bold text-emerald-800 dark:text-emerald-200">{{ \App\Support\MoneyHelper::formatCents($run->total_net_sen) }}</div>
            @if ($varianceSummary !== null && $varianceSummary['net_diff_sen'] !== 0)
                <div class="mt-0.5 text-xs font-medium {{ $varianceSummary['net_diff_sen'] > 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                    {{ ($varianceSummary['net_diff_sen'] > 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($varianceSummary['net_diff_sen'])) }}
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.payroll_run.fields.total_employer') }}</div>
            <div class="mt-1 text-xl font-bold text-gray-900 dark:text-white">{{ \App\Support\MoneyHelper::formatCents($run->total_employer_contributions_sen) }}</div>
            @if ($varianceSummary !== null && $varianceSummary['employer_diff_sen'] !== 0)
                <div class="mt-0.5 text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ ($varianceSummary['employer_diff_sen'] > 0 ? '+' : '-').\App\Support\MoneyHelper::formatCents(abs($varianceSummary['employer_diff_sen'])) }}
                </div>
            @endif
        </div>
    </div>

    {{-- Pre-Flight Check & Active Customizations Strip --}}
    @php
        $chips = [];
        if ($preflight['pending_ot_count'] > 0) {
            $chips[] = ['color' => 'amber', 'label' => __('hrppn.resources.payroll_run.preflight.pending_ot', ['count' => $preflight['pending_ot_count']])];
        }
        if ($preflight['pending_claims_count'] > 0) {
            $chips[] = ['color' => 'amber', 'label' => __('hrppn.resources.payroll_run.preflight.pending_claims', ['count' => $preflight['pending_claims_count']])];
        }
        if ($preflight['pending_unpaid_leave_count'] > 0) {
            $chips[] = ['color' => 'amber', 'label' => __('hrppn.resources.payroll_run.preflight.pending_leave', ['count' => $preflight['pending_unpaid_leave_count']])];
        }
        if ($preflight['min_wage_warning_count'] > 0) {
            $chips[] = ['color' => 'rose', 'label' => __('hrppn.resources.payroll_run.preflight.min_wage', ['count' => $preflight['min_wage_warning_count']])];
        }
        if ($preflight['low_net_warning_count'] > 0) {
            $chips[] = ['color' => 'rose', 'label' => __('hrppn.resources.payroll_run.preflight.low_net', ['count' => $preflight['low_net_warning_count']])];
        }
        if ($preflight['maturing_loans_count'] > 0) {
            $chips[] = ['color' => 'sky', 'label' => __('hrppn.resources.payroll_run.preflight.maturing_loans', ['count' => $preflight['maturing_loans_count']])];
        }
        if ($preflight['salary_changes_count'] > 0) {
            $chips[] = ['color' => 'sky', 'label' => __('hrppn.resources.payroll_run.preflight.salary_changes', ['count' => $preflight['salary_changes_count']])];
        }
        if ($preflight['adjustments_count'] > 0) {
            $chips[] = ['color' => 'emerald', 'label' => __('hrppn.resources.payroll_run.preflight.adjustments', ['count' => $preflight['adjustments_count']])];
        }
        if ($preflight['overrides_count'] > 0) {
            $chips[] = ['color' => 'indigo', 'label' => __('hrppn.resources.payroll_run.preflight.overrides', ['count' => $preflight['overrides_count']])];
        }
        if ($preflight['loan_overrides_count'] > 0) {
            $chips[] = ['color' => 'indigo', 'label' => __('hrppn.resources.payroll_run.preflight.loan_overrides', ['count' => $preflight['loan_overrides_count']])];
        }
        if ($preflight['excluded_count'] > 0) {
            $chips[] = ['color' => 'gray', 'label' => __('hrppn.resources.payroll_run.preflight.excluded', ['count' => $preflight['excluded_count']])];
        }

        $colorMap = [
            'amber' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/50 dark:bg-amber-950/40 dark:text-amber-300',
            'rose' => 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800/50 dark:bg-rose-950/40 dark:text-rose-300',
            'sky' => 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800/50 dark:bg-sky-950/40 dark:text-sky-300',
            'emerald' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/50 dark:bg-emerald-950/40 dark:text-emerald-300',
            'indigo' => 'border-indigo-200 bg-indigo-50 text-indigo-800 dark:border-indigo-800/50 dark:bg-indigo-950/40 dark:text-indigo-300',
            'gray' => 'border-gray-200 bg-gray-50 text-gray-700 dark:border-white/10 dark:bg-gray-800 dark:text-gray-300',
        ];
    @endphp

    @if ($chips !== [])
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                {{ __('hrppn.resources.payroll_run.preflight.heading') }}
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($chips as $chip)
                    <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium {{ $colorMap[$chip['color']] ?? $colorMap['gray'] }}">
                        {{ $chip['label'] }}
                    </span>
                @endforeach
            </div>
        </div>
    @endif
</div>
