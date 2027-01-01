<x-filament-panels::page>
    @php
        $canEdit = $this->canEditRun($run);
        $canApprove = $this->canApproveRun($run);
        $canLock = $this->canLockRun($run);
        $isLocked = $run !== null && $run->isLocked();
        $fmt = fn (int $sen): string => $sen === 0 ? '—' : \App\Support\MoneyHelper::formatCents($sen);
        $fmtTotal = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
    @endphp

    <div class="space-y-4">
        {{-- Simple 3-Step Guide --}}
        @php
            $step = match (true) {
                $run === null => 1,
                $run->status === \App\Enums\PayrollStatus::Approved, $run->status === \App\Enums\PayrollStatus::Locked => 3,
                default => 2,
            };
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-2.5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 {{ $step === 1 ? 'bg-primary-600 text-white' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' }}">
                    <span>1</span> {{ __('hrppn.payroll_review.steps.select_month') }}
                </span>
                <span class="text-gray-300 dark:text-gray-700">→</span>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 {{ $step === 2 ? 'bg-primary-600 text-white' : ($step > 2 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400') }}">
                    <span>2</span> {{ __('hrppn.payroll_review.steps.review_tick') }}
                    @if ($grid !== null)
                        <span class="opacity-85">({{ $grid['reviewed_count'] }}/{{ $grid['all_rows_count'] }})</span>
                    @endif
                </span>
                <span class="text-gray-300 dark:text-gray-700">→</span>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 {{ $step === 3 ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">
                    <span>3</span> {{ __('hrppn.payroll_review.steps.finish_download') }}
                </span>
            </div>

            @if ($run !== null)
                <x-filament::badge :color="$run->status->getColor()">
                    {{ $run->status->getLabel() }}
                </x-filament::badge>
            @endif
        </div>

        {{-- Top Toolbar: Run Selector & Primary Actions --}}
        <div class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm lg:flex-row lg:items-end lg:justify-between dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-1 flex-wrap items-end gap-2.5">
                <div class="w-full sm:w-72">
                    <label for="pr-run-select" class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                        {{ __('hrppn.payroll_review.fields.select_run') }}
                    </label>
                    <select
                        id="pr-run-select"
                        wire:model.live="selectedRunId"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                    >
                        @forelse ($runs as $optRun)
                            <option value="{{ $optRun->getKey() }}">
                                {{ $optRun->period_label }} — {{ $optRun->status->getLabel() }} ({{ $optRun->total_employees }} staf)
                            </option>
                        @empty
                            <option value="">{{ __('hrppn.payroll_review.empty.no_runs') }}</option>
                        @endforelse
                    </select>
                </div>

                @if ($this->canCreateRun())
                    <x-filament::button
                        wire:click="openCreateRunModal"
                        color="primary"
                        size="sm"
                        outlined
                        icon="heroicon-o-plus"
                    >
                        {{ __('hrppn.payroll_review.actions.new_month') }}
                    </x-filament::button>
                @endif

                @if ($run !== null)
                    <span class="pb-1.5 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('hrppn.resources.payroll_run.fields.pay_date') }}:
                        <strong class="text-gray-800 dark:text-gray-200">{{ $run->pay_date->format('d/m/Y') }}</strong>
                    </span>
                @endif
            </div>

            @if ($run !== null)
                <div class="flex flex-wrap items-center gap-2">
                    @if ($canEdit)
                        <x-filament::button
                            wire:click="recomputeRun"
                            wire:confirm="{{ __('hrppn.payroll_review.confirm.recompute') }}"
                            color="gray"
                            size="sm"
                            outlined
                            icon="heroicon-o-arrow-path"
                        >
                            {{ __('hrppn.payroll_review.actions.recompute') }}
                        </x-filament::button>
                    @endif

                    @if ($canApprove)
                        <x-filament::button
                            wire:click="openFinalizeModal"
                            color="success"
                            size="sm"
                            icon="heroicon-o-check-badge"
                        >
                            {{ __('hrppn.payroll_review.actions.finalize_approve') }}
                        </x-filament::button>
                    @elseif ($canLock)
                        <x-filament::button
                            wire:click="lockRun"
                            wire:confirm="{{ __('hrppn.payroll_review.confirm.lock') }}"
                            color="warning"
                            size="sm"
                            icon="heroicon-o-lock-closed"
                        >
                            {{ __('hrppn.resources.payroll_run.actions.lock') }}
                        </x-filament::button>
                    @endif

                    <x-filament::button
                        tag="a"
                        :href="$this->getRunDetailUrl($run)"
                        color="gray"
                        size="sm"
                        icon="heroicon-o-cog-6-tooth"
                    >
                        {{ __('hrppn.payroll_review.actions.advanced_options') }}
                    </x-filament::button>
                </div>
            @endif
        </div>

        {{-- One-Stop Download Strip (once Approved / Locked) --}}
        @if ($run !== null && $run->isPublishedToStaff() && $grid !== null && $grid['all_rows_count'] > 0)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/80 px-4 py-2.5 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                <div class="flex items-center gap-2 text-xs font-semibold text-emerald-900 dark:text-emerald-200">
                    <x-filament::icon icon="heroicon-o-check-circle" class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                    <span>{{ __('hrppn.payroll_review.downloads.heading') }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <a href="{{ route('payroll.run.payment-list-excel', ['payrollRun' => $run]) }}" class="rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-gray-900 dark:text-emerald-300">
                        Excel Bayaran
                    </a>
                    <a href="{{ route('payroll.run.payment-list-pdf', ['payrollRun' => $run]) }}" target="_blank" class="rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-gray-900 dark:text-emerald-300">
                        PDF Bayaran
                    </a>
                    <a href="{{ route('payroll.run.payslips-pdf', ['payrollRun' => $run, 'paper' => 'a4']) }}" target="_blank" class="rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-gray-900 dark:text-emerald-300">
                        Slip Pukal (A4)
                    </a>
                    <a href="{{ route('payroll.run.payslips-zip', ['payrollRun' => $run, 'paper' => 'a4', 'protected' => 1]) }}" class="rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-gray-900 dark:text-emerald-300">
                        ZIP Slip
                    </a>
                    <a href="{{ route('payroll.run.epf-ecaruman', ['payrollRun' => $run]) }}" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-gray-700 hover:bg-gray-100 dark:border-white/15 dark:bg-gray-900 dark:text-gray-300">
                        KWSP
                    </a>
                    <a href="{{ route('payroll.run.perkeso-assist', ['payrollRun' => $run]) }}" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-gray-700 hover:bg-gray-100 dark:border-white/15 dark:bg-gray-900 dark:text-gray-300">
                        PERKESO
                    </a>
                    <a href="{{ route('payroll.run.lhdn-cp39', ['payrollRun' => $run]) }}" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-gray-700 hover:bg-gray-100 dark:border-white/15 dark:bg-gray-900 dark:text-gray-300">
                        LHDN CP39
                    </a>
                </div>
            </div>
        @endif

        @if ($run === null || $grid === null)
            <div class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center dark:border-white/15 dark:bg-gray-900">
                <x-filament::icon icon="heroicon-o-table-cells" class="mx-auto h-10 w-10 text-gray-400" />
                <p class="mt-3 text-sm font-semibold text-gray-800 dark:text-gray-200">
                    {{ __('hrppn.payroll_review.empty.no_runs') }}
                </p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('hrppn.payroll_review.empty.no_runs_hint') }}
                </p>
                @if ($this->canCreateRun())
                    <div class="mt-4">
                        <x-filament::button wire:click="openCreateRunModal" color="primary" size="sm" icon="heroicon-o-plus">
                            {{ __('hrppn.payroll_review.actions.new_month') }}
                        </x-filament::button>
                    </div>
                @endif
            </div>
        @else
            {{-- Live Progress & Running Totals KPI Strip --}}
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                <div class="col-span-2 rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm lg:col-span-2 dark:border-white/10 dark:bg-gray-900">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                            {{ __('hrppn.payroll_review.kpi.progress') }}
                        </span>
                        <span class="text-xs font-bold {{ $grid['remaining_count'] === 0 && $grid['all_rows_count'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $grid['progress_percent'] }}%
                        </span>
                    </div>
                    <div class="mt-1.5 flex items-baseline gap-2">
                        <span class="text-xl font-bold tabular-nums text-gray-900 dark:text-white">
                            {{ $grid['reviewed_count'] }} / {{ $grid['all_rows_count'] }}
                        </span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            @if ($grid['remaining_count'] > 0)
                                ({{ __('hrppn.payroll_review.kpi.remaining_short', ['count' => $grid['remaining_count']]) }})
                            @else
                                ({{ __('hrppn.payroll_review.kpi.all_done') }})
                            @endif
                        </span>
                    </div>
                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                        <div
                            class="h-full rounded-full transition-all duration-300 {{ $grid['remaining_count'] === 0 && $grid['all_rows_count'] > 0 ? 'bg-emerald-500' : 'bg-primary-600' }}"
                            style="width: {{ $grid['progress_percent'] }}%"
                        ></div>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="text-[11px] font-medium text-gray-500 dark:text-gray-400">
                        {{ __('hrppn.relations.payroll_items.basic_salary') }}
                    </div>
                    <div class="mt-1 text-base font-bold tabular-nums text-gray-900 dark:text-white">
                        {{ $fmtTotal($grid['grand_totals']['new_basic_sen']) }}
                    </div>
                    <div class="mt-0.5 text-[11px] tabular-nums text-gray-500 dark:text-gray-400">
                        OK: {{ $fmtTotal($grid['reviewed_totals']['new_basic_sen']) }}
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="text-[11px] font-medium text-gray-500 dark:text-gray-400">
                        {{ __('hrppn.payroll_review.kpi.deductions') }}
                    </div>
                    <div class="mt-1 text-base font-bold tabular-nums text-rose-600 dark:text-rose-400">
                        {{ $fmtTotal($grid['grand_totals']['total_deductions_sen']) }}
                    </div>
                    <div class="mt-0.5 text-[11px] tabular-nums text-gray-500 dark:text-gray-400">
                        OK: {{ $fmtTotal($grid['reviewed_totals']['total_deductions_sen']) }}
                    </div>
                </div>

                <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 shadow-sm dark:border-emerald-800/50 dark:bg-emerald-950/35">
                    <div class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                        {{ __('hrppn.payroll_review.kpi.net_pay') }}
                    </div>
                    <div class="mt-1 text-base font-bold tabular-nums text-emerald-800 dark:text-emerald-200">
                        {{ $fmtTotal($grid['grand_totals']['net_salary_sen']) }}
                    </div>
                    <div class="mt-0.5 text-[11px] font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">
                        OK: {{ $fmtTotal($grid['reviewed_totals']['net_salary_sen']) }}
                    </div>
                </div>
            </div>

            {{-- Overlooked Issues Alert Banner --}}
            @if ($issues !== null && ($issues['has_warnings'] || $issues['has_blocking']))
                <div class="rounded-xl border {{ $issues['has_warnings'] ? 'border-amber-300 bg-amber-50/90 dark:border-amber-700/60 dark:bg-amber-950/30' : 'border-sky-200 bg-sky-50/80 dark:border-sky-800/50 dark:bg-sky-950/30' }} px-4 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold {{ $issues['has_warnings'] ? 'text-amber-900 dark:text-amber-200' : 'text-sky-900 dark:text-sky-200' }}">
                            <x-filament::icon
                                icon="heroicon-o-exclamation-triangle"
                                class="h-4 w-4 shrink-0 {{ $issues['has_warnings'] ? 'text-amber-600 dark:text-amber-400' : 'text-sky-600 dark:text-sky-400' }}"
                            />
                            <span>{{ __('hrppn.payroll_review.alerts.heading') }}:</span>

                            @if (count($issues['unreviewed_items']) > 0)
                                <button type="button" wire:click="filterTo('unreviewed')" class="rounded-full bg-white/80 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-300 hover:bg-white dark:bg-gray-900/60 dark:text-amber-300 dark:ring-amber-700">
                                    {{ __('hrppn.payroll_review.alerts.unreviewed', ['count' => count($issues['unreviewed_items'])]) }}
                                </button>
                            @endif

                            @if (count($issues['terminated_in_run']) > 0)
                                <button type="button" wire:click="filterTo('left')" class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-800 ring-1 ring-rose-300 hover:bg-rose-200 dark:bg-rose-950 dark:text-rose-300 dark:ring-rose-800">
                                    {{ __('hrppn.payroll_review.alerts.terminated', ['count' => count($issues['terminated_in_run'])]) }}
                                </button>
                            @endif

                            @if (count($issues['missing_active_staff']) > 0)
                                <span class="rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-semibold text-orange-800 ring-1 ring-orange-300 dark:bg-orange-950 dark:text-orange-300 dark:ring-orange-800">
                                    {{ __('hrppn.payroll_review.alerts.missing_active', ['count' => count($issues['missing_active_staff'])]) }}
                                </span>
                            @endif

                            @if (count($issues['zero_net_items']) > 0)
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-800 ring-1 ring-rose-300 dark:bg-rose-950 dark:text-rose-300 dark:ring-rose-800">
                                    {{ __('hrppn.payroll_review.alerts.zero_net', ['count' => count($issues['zero_net_items'])]) }}
                                </span>
                            @endif

                            @if (count($issues['min_wage_items']) > 0)
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-800 ring-1 ring-rose-300 dark:bg-rose-950 dark:text-rose-300 dark:ring-rose-800">
                                    {{ __('hrppn.payroll_review.alerts.min_wage', ['count' => count($issues['min_wage_items'])]) }}
                                </span>
                            @endif

                            @php
                                $pendingCount = $issues['preflight']['pending_ot_count'] + $issues['preflight']['pending_claims_count'] + $issues['preflight']['pending_unpaid_leave_count'];
                            @endphp
                            @if ($pendingCount > 0)
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 ring-1 ring-amber-300 dark:bg-amber-950 dark:text-amber-300 dark:ring-amber-700">
                                    {{ __('hrppn.payroll_review.alerts.pending_approvals', ['count' => $pendingCount]) }}
                                </span>
                            @endif
                        </div>

                        <button
                            type="button"
                            wire:click="toggleIssuesPanel"
                            class="text-xs font-semibold underline underline-offset-2 {{ $issues['has_warnings'] ? 'text-amber-900 dark:text-amber-200' : 'text-sky-900 dark:text-sky-200' }}"
                        >
                            {{ $showIssuesPanel ? __('hrppn.payroll_review.actions.hide_details') : __('hrppn.payroll_review.actions.show_details') }}
                        </button>
                    </div>

                    @if ($showIssuesPanel)
                        <div class="mt-3 grid gap-3 border-t border-amber-200/80 pt-3 text-xs md:grid-cols-2 lg:grid-cols-3 dark:border-amber-800/50">
                            @if (count($issues['terminated_in_run']) > 0)
                                <div class="rounded-lg border border-rose-200 bg-white p-2.5 dark:border-rose-800/60 dark:bg-gray-900">
                                    <div class="mb-1.5 font-semibold text-rose-700 dark:text-rose-400">
                                        {{ __('hrppn.payroll_review.alerts.terminated_title') }}
                                    </div>
                                    <ul class="space-y-1">
                                        @foreach ($issues['terminated_in_run'] as $t)
                                            <li class="flex items-center justify-between gap-2">
                                                <span class="truncate">
                                                    <strong>{{ $t['staff_no'] }}</strong> {{ $t['employee_name'] }}
                                                    <span class="text-rose-600 dark:text-rose-400">({{ $t['status_label'] }}{{ $t['terminated_at'] ? ' '.$t['terminated_at'] : '' }})</span>
                                                </span>
                                                <a href="{{ $this->getStaffProfileUrl($t['employment_id']) }}" target="_blank" class="shrink-0 font-semibold text-primary-600 hover:underline dark:text-primary-400">
                                                    Profil
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if (count($issues['missing_active_staff']) > 0)
                                <div class="rounded-lg border border-orange-200 bg-white p-2.5 dark:border-orange-800/60 dark:bg-gray-900">
                                    <div class="mb-1.5 font-semibold text-orange-700 dark:text-orange-400">
                                        {{ __('hrppn.payroll_review.alerts.missing_active_title') }}
                                    </div>
                                    <ul class="max-h-36 space-y-1 overflow-y-auto">
                                        @foreach ($issues['missing_active_staff'] as $m)
                                            <li class="flex items-center justify-between gap-2">
                                                <span class="truncate"><strong>{{ $m['staff_no'] }}</strong> {{ $m['employee_name'] }}</span>
                                                <a href="{{ $this->getStaffProfileUrl($m['employment_id']) }}" target="_blank" class="shrink-0 font-semibold text-primary-600 hover:underline dark:text-primary-400">
                                                    Profil
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if (count($issues['unreviewed_items']) > 0)
                                <div class="rounded-lg border border-amber-200 bg-white p-2.5 dark:border-amber-800/60 dark:bg-gray-900">
                                    <div class="mb-1.5 font-semibold text-amber-800 dark:text-amber-300">
                                        {{ __('hrppn.payroll_review.alerts.unreviewed_title') }} ({{ count($issues['unreviewed_items']) }})
                                    </div>
                                    <ul class="max-h-36 space-y-0.5 overflow-y-auto text-gray-700 dark:text-gray-300">
                                        @foreach (array_slice($issues['unreviewed_items'], 0, 12) as $u)
                                            <li><strong>{{ $u['staff_no'] }}</strong> — {{ $u['employee_name'] }}</li>
                                        @endforeach
                                        @if (count($issues['unreviewed_items']) > 12)
                                            <li class="italic text-gray-500">... +{{ count($issues['unreviewed_items']) - 12 }} lagi</li>
                                        @endif
                                    </ul>
                                </div>
                            @endif

                            @if (count($issues['zero_net_items']) > 0 || count($issues['min_wage_items']) > 0)
                                <div class="rounded-lg border border-rose-200 bg-white p-2.5 dark:border-rose-800/60 dark:bg-gray-900">
                                    <div class="mb-1.5 font-semibold text-rose-700 dark:text-rose-400">
                                        {{ __('hrppn.payroll_review.alerts.pay_warning_title') }}
                                    </div>
                                    <ul class="space-y-1 text-gray-700 dark:text-gray-300">
                                        @foreach ($issues['zero_net_items'] as $z)
                                            <li><strong>{{ $z['staff_no'] }}</strong> {{ $z['employee_name'] }} — Gaji Bersih RM 0</li>
                                        @endforeach
                                        @foreach ($issues['min_wage_items'] as $mw)
                                            <li><strong>{{ $mw['staff_no'] }}</strong> {{ $mw['employee_name'] }} — Bawah Gaji Min.</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            {{-- Filter & Bulk Tick Bar --}}
            <div class="flex flex-col gap-2.5 rounded-xl border border-gray-200 bg-white p-3 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-gray-900">
                <div class="flex flex-wrap items-center gap-2">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('hrppn.payroll_review.filters.search_placeholder') }}"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 sm:w-56 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                    />

                    <select
                        wire:model.live="departmentFilter"
                        class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                    >
                        <option value="">{{ __('hrppn.payroll_review.filters.all_departments') }}</option>
                        @foreach ($grid['departments'] as $dept)
                            <option value="{{ $dept }}">{{ $dept }}</option>
                        @endforeach
                    </select>

                    <select
                        wire:model.live="statusFilter"
                        class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                    >
                        <option value="all">{{ __('hrppn.payroll_review.filters.status_all') }}</option>
                        <option value="unreviewed">{{ __('hrppn.payroll_review.filters.status_unreviewed') }}</option>
                        <option value="reviewed">{{ __('hrppn.payroll_review.filters.status_reviewed') }}</option>
                        <option value="warnings">{{ __('hrppn.payroll_review.filters.status_warnings') }}</option>
                        <option value="left">{{ __('hrppn.payroll_review.filters.status_left') }}</option>
                    </select>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if (! $isLocked && $grid['all_rows_count'] > 0)
                        <x-filament::button
                            wire:click="tickAllFiltered"
                            color="success"
                            size="xs"
                            outlined
                            icon="heroicon-o-check"
                        >
                            {{ __('hrppn.payroll_review.actions.tick_filtered') }}
                        </x-filament::button>

                        @if ($grid['reviewed_count'] > 0)
                            <x-filament::button
                                wire:click="clearAllTicks"
                                wire:confirm="{{ __('hrppn.payroll_review.confirm.clear_ticks') }}"
                                color="gray"
                                size="xs"
                                outlined
                                icon="heroicon-o-x-mark"
                            >
                                {{ __('hrppn.payroll_review.actions.clear_ticks') }}
                            </x-filament::button>
                        @endif
                    @endif
                </div>
            </div>

            {{-- Excel-Style Bordered Spreadsheet Table --}}
            @if ($grid['all_rows_count'] === 0)
                <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center dark:border-white/15 dark:bg-gray-900">
                    <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                        {{ __('hrppn.payroll_review.empty.no_items') }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('hrppn.payroll_review.empty.no_items_hint') }}
                    </p>
                </div>
            @else
                @php
                    $earnCols = $grid['earning_columns'];
                    $dedCols = $grid['deduction_columns'];
                    $earnColspan = count($earnCols) + 1;
                    $dedColspan = 5 + count($dedCols) + 1;
                @endphp

                <div class="hrppn-excel-wrap rounded-xl border border-slate-300 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div class="hrppn-excel-scroll">
                        <table class="hrppn-excel-table">
                            <thead>
                                {{-- Tier 1: Grouped Section Headers --}}
                                <tr class="hrppn-excel-group-row">
                                    <th rowspan="2" class="hrppn-sticky-col hrppn-col-tick hrppn-th-neutral text-center">
                                        OK
                                    </th>
                                    <th rowspan="2" class="hrppn-sticky-col hrppn-col-staffno hrppn-th-neutral text-left">
                                        {{ __('hrppn.relations.payroll_items.staff_no') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-sticky-col hrppn-col-name hrppn-sticky-edge hrppn-th-neutral text-left">
                                        {{ __('hrppn.relations.payroll_items.employee_name') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-neutral text-center">
                                        {{ __('hrppn.payroll_review.columns.status') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-basic text-right">
                                        {{ __('hrppn.relations.payroll_items.basic_salary') }}
                                    </th>
                                    <th colspan="{{ $earnColspan }}" class="hrppn-th-earn text-center">
                                        {{ __('hrppn.payroll_review.groups.allowances') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-gross text-right">
                                        {{ __('hrppn.relations.payroll_items.gross_pay') }}
                                    </th>
                                    <th colspan="{{ $dedColspan }}" class="hrppn-th-ded text-center">
                                        {{ __('hrppn.payroll_review.groups.deductions') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-net text-right">
                                        {{ __('hrppn.relations.payroll_items.net_pay') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-neutral text-right">
                                        {{ __('hrppn.payroll_review.columns.employer') }}
                                    </th>
                                    <th rowspan="2" class="hrppn-th-neutral text-left">
                                        {{ __('hrppn.payroll_review.columns.note_actions') }}
                                    </th>
                                </tr>

                                {{-- Tier 2: Specific Column Headers --}}
                                <tr class="hrppn-excel-subhead-row">
                                    @foreach ($earnCols as $col)
                                        <th class="hrppn-th-earn-sub text-right">{{ $col['label'] }}</th>
                                    @endforeach
                                    <th class="hrppn-th-earn-tot text-right font-bold">{{ __('hrppn.payroll_review.columns.total_allowances') }}</th>

                                    <th class="hrppn-th-ded-sub text-right">KWSP</th>
                                    <th class="hrppn-th-ded-sub text-right">PERKESO</th>
                                    <th class="hrppn-th-ded-sub text-right">SIP</th>
                                    <th class="hrppn-th-ded-sub text-right">PCB</th>
                                    <th class="hrppn-th-ded-sub text-right">Zakat</th>
                                    @foreach ($dedCols as $col)
                                        <th class="hrppn-th-ded-sub text-right">{{ $col['label'] }}</th>
                                    @endforeach
                                    <th class="hrppn-th-ded-tot text-right font-bold">{{ __('hrppn.payroll_review.columns.total_deductions') }}</th>
                                </tr>
                            </thead>

                            <tbody>
                                @forelse ($grid['rows'] as $row)
                                    @php
                                        $rowBg = match (true) {
                                            $row['is_left'] => 'hrppn-row-left',
                                            $row['is_reviewed'] => 'hrppn-row-reviewed',
                                            $row['has_any_warning'] => 'hrppn-row-warning',
                                            default => '',
                                        };
                                    @endphp
                                    <tr wire:key="pr-row-{{ $row['item_id'] }}" class="{{ $rowBg }}">
                                        {{-- Sticky Checkbox --}}
                                        <td class="hrppn-sticky-col hrppn-col-tick text-center">
                                            <label class="inline-flex cursor-pointer items-center justify-center p-0.5" title="{{ $row['is_reviewed'] ? ($row['reviewer_name'].' • '.$row['reviewed_at']) : __('hrppn.payroll_review.actions.tick_tooltip') }}">
                                                <input
                                                    type="checkbox"
                                                    wire:click="toggleReview({{ $row['item_id'] }})"
                                                    @checked($row['is_reviewed'])
                                                    @disabled($isLocked)
                                                    class="h-4 w-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-600 dark:bg-slate-800"
                                                />
                                            </label>
                                        </td>

                                        {{-- Sticky Staff No --}}
                                        <td class="hrppn-sticky-col hrppn-col-staffno whitespace-nowrap font-semibold text-gray-800 dark:text-gray-100">
                                            {{ $row['staff_no'] }}
                                        </td>

                                        {{-- Sticky Name + Reviewer Meta --}}
                                        <td class="hrppn-sticky-col hrppn-col-name hrppn-sticky-edge">
                                            <div class="flex items-start justify-between gap-1.5">
                                                <div class="min-w-0">
                                                    <a
                                                        href="{{ $this->getStaffProfileUrl($row['employment_id']) }}"
                                                        target="_blank"
                                                        class="block truncate font-semibold text-gray-900 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400"
                                                        title="{{ $row['employee_name'] }}"
                                                    >
                                                        {{ $row['employee_name'] }}
                                                    </a>
                                                    <div class="flex flex-wrap items-center gap-1 text-[10px] text-gray-500 dark:text-gray-400">
                                                        <span>{{ $row['department_name'] }}</span>
                                                        @if ($row['is_prorated'])
                                                            <span class="rounded bg-sky-100 px-1 font-semibold text-sky-700 dark:bg-sky-900/50 dark:text-sky-300">Pro-rata</span>
                                                        @endif
                                                        @if ($row['has_min_wage_warning'])
                                                            <span class="rounded bg-rose-100 px-1 font-semibold text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">&lt; Gaji Min.</span>
                                                        @endif
                                                        @if ($row['is_zero_net'])
                                                            <span class="rounded bg-rose-100 px-1 font-semibold text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">Bersih 0</span>
                                                        @endif
                                                    </div>
                                                    @if ($row['is_reviewed'] && $row['reviewer_name'])
                                                        <div class="mt-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-400">
                                                            ✓ {{ $row['reviewer_name'] }} ({{ $row['reviewed_at'] }})
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>

                                        {{-- Status Staf (Aktif / Dah Berhenti) --}}
                                        <td class="whitespace-nowrap text-center">
                                            <a
                                                href="{{ $this->getStaffProfileUrl($row['employment_id']) }}"
                                                target="_blank"
                                                title="{{ __('hrppn.payroll_review.actions.open_profile') }}"
                                                class="inline-flex flex-col items-center gap-0.5 hover:opacity-80"
                                            >
                                                <x-filament::badge :color="$row['status_color']" size="sm">
                                                    {{ $row['status_label'] }}
                                                </x-filament::badge>
                                                @if ($row['terminated_at'])
                                                    <span class="text-[10px] font-medium text-rose-600 dark:text-rose-400">
                                                        {{ $row['terminated_at'] }}
                                                    </span>
                                                @endif
                                            </a>
                                        </td>

                                        {{-- Gaji Pokok --}}
                                        <td class="hrppn-num font-semibold text-slate-900 dark:text-white">
                                            {{ $fmtTotal($row['new_basic_sen']) }}
                                        </td>

                                        {{-- Dynamic Allowances / Earnings --}}
                                        @foreach ($earnCols as $col)
                                            @php $val = $row['earnings'][$col['code']] ?? 0; @endphp
                                            <td class="hrppn-num {{ $val > 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-300 dark:text-slate-700' }}">
                                                @if ($col['code'] === 'CLAIM' && $val > 0)
                                                    <button
                                                        type="button"
                                                        wire:click="openClaimsModal({{ $row['employment_id'] }})"
                                                        title="Klik untuk lihat butiran tuntutan & resit"
                                                        class="font-semibold text-emerald-700 underline decoration-dotted underline-offset-2 hover:text-primary-600 dark:text-emerald-300 dark:hover:text-primary-400"
                                                    >
                                                        {{ $fmt($val) }}
                                                    </button>
                                                @elseif ($col['code'] === 'OVERTIME' && $val > 0)
                                                    <button
                                                        type="button"
                                                        wire:click="openOvertimeModal({{ $row['employment_id'] }})"
                                                        title="Klik untuk lihat butiran kerja lebih masa (OT)"
                                                        class="font-semibold text-emerald-700 underline decoration-dotted underline-offset-2 hover:text-primary-600 dark:text-emerald-300 dark:hover:text-primary-400"
                                                    >
                                                        {{ $fmt($val) }}
                                                    </button>
                                                @else
                                                    {{ $fmt($val) }}
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="hrppn-num bg-emerald-50/40 font-semibold text-emerald-800 dark:bg-emerald-950/20 dark:text-emerald-300">
                                            {{ $fmt($row['total_allowances_all_sen']) }}
                                        </td>

                                        {{-- Gaji Kasar --}}
                                        <td class="hrppn-num bg-sky-50/40 font-bold text-sky-900 dark:bg-sky-950/20 dark:text-sky-200">
                                            {{ $fmtTotal($row['gross_salary_sen']) }}
                                        </td>

                                        {{-- Statutory Deductions --}}
                                        <td class="hrppn-num">{{ $fmt($row['epf_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmt($row['socso_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmt($row['eis_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmt($row['pcb_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmt($row['zakat_sen']) }}</td>

                                        {{-- Dynamic Other Deductions / Loans --}}
                                        @foreach ($dedCols as $col)
                                            @php $val = $row['deductions'][$col['code']] ?? 0; @endphp
                                            <td class="hrppn-num {{ $val > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-gray-300 dark:text-slate-700' }}">
                                                {{ $fmt($val) }}
                                            </td>
                                        @endforeach
                                        <td class="hrppn-num bg-rose-50/40 font-semibold text-rose-800 dark:bg-rose-950/20 dark:text-rose-300">
                                            {{ $fmt($row['total_deductions_sen']) }}
                                        </td>

                                        {{-- Gaji Bersih --}}
                                        <td class="hrppn-num bg-emerald-50/60 font-bold {{ $row['is_zero_net'] ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-800 dark:text-emerald-200' }} dark:bg-emerald-950/30">
                                            {{ $fmtTotal($row['net_salary_sen']) }}
                                        </td>

                                        {{-- Caruman Majikan --}}
                                        <td class="hrppn-num text-gray-600 dark:text-gray-300">
                                            {{ $fmt($row['total_employer_cost_sen']) }}
                                        </td>

                                        {{-- Nota & Tindakan --}}
                                        <td class="whitespace-nowrap">
                                            <div class="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    wire:click="openBreakdown({{ $row['item_id'] }})"
                                                    title="{{ __('hrppn.relations.payroll_items.actions.breakdown') }}"
                                                    class="rounded p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-slate-800 dark:hover:text-white"
                                                >
                                                    <x-filament::icon icon="heroicon-o-eye" class="h-4 w-4" />
                                                </button>

                                                <button
                                                    type="button"
                                                    wire:click="openNoteModal({{ $row['item_id'] }})"
                                                    title="{{ $row['review_note'] ? $row['review_note'] : __('hrppn.payroll_review.actions.add_note') }}"
                                                    class="rounded p-1 {{ $row['review_note'] ? 'text-amber-600 bg-amber-50 dark:text-amber-400 dark:bg-amber-950/50' : 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-slate-800' }}"
                                                >
                                                    <x-filament::icon icon="heroicon-o-chat-bubble-left-ellipsis" class="h-4 w-4" />
                                                </button>

                                                <a
                                                    href="{{ $this->getStaffProfileUrl($row['employment_id']) }}"
                                                    target="_blank"
                                                    title="{{ __('hrppn.payroll_review.actions.open_profile') }}"
                                                    class="rounded p-1 text-primary-600 hover:bg-primary-50 dark:text-primary-400 dark:hover:bg-primary-950/50"
                                                >
                                                    <x-filament::icon icon="heroicon-o-user-circle" class="h-4 w-4" />
                                                </a>
                                            </div>
                                            @if ($row['review_note'])
                                                <div class="mt-0.5 max-w-[140px] truncate text-[10px] text-amber-700 dark:text-amber-400" title="{{ $row['review_note'] }}">
                                                    {{ $row['review_note'] }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ 10 + count($earnCols) + count($dedCols) }}" class="py-8 text-center text-xs text-gray-500 dark:text-gray-400">
                                            {{ __('hrppn.payroll_review.empty.no_filter_matches') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>

                            {{-- Excel-Style Totals Footer --}}
                            <tfoot>
                                {{-- Row 1: Reviewed / Ticked Only --}}
                                <tr class="hrppn-total-reviewed">
                                    <td colspan="4" class="hrppn-sticky-col hrppn-sticky-edge hrppn-total-label">
                                        ✓ {{ __('hrppn.payroll_review.totals.reviewed', ['count' => $grid['reviewed_totals']['count']]) }}
                                    </td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['new_basic_sen']) }}</td>
                                    @foreach ($earnCols as $col)
                                        <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['earnings'][$col['code']] ?? 0) }}</td>
                                    @endforeach
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['total_allowances_all_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['gross_salary_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['epf_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['socso_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['eis_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['pcb_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['zakat_sen']) }}</td>
                                    @foreach ($dedCols as $col)
                                        <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['deductions'][$col['code']] ?? 0) }}</td>
                                    @endforeach
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['total_deductions_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['net_salary_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['reviewed_totals']['total_employer_cost_sen']) }}</td>
                                    <td></td>
                                </tr>

                                {{-- Row 2: Grand Total (All Staff) --}}
                                <tr class="hrppn-total-grand">
                                    <td colspan="4" class="hrppn-sticky-col hrppn-sticky-edge hrppn-total-label">
                                        Σ {{ __('hrppn.payroll_review.totals.grand', ['count' => $grid['grand_totals']['count']]) }}
                                    </td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['new_basic_sen']) }}</td>
                                    @foreach ($earnCols as $col)
                                        <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['earnings'][$col['code']] ?? 0) }}</td>
                                    @endforeach
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['total_allowances_all_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['gross_salary_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['epf_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['socso_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['eis_employee_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['pcb_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['zakat_sen']) }}</td>
                                    @foreach ($dedCols as $col)
                                        <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['deductions'][$col['code']] ?? 0) }}</td>
                                    @endforeach
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['total_deductions_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['net_salary_sen']) }}</td>
                                    <td class="hrppn-num">{{ $fmtTotal($grid['grand_totals']['total_employer_cost_sen']) }}</td>
                                    <td></td>
                                </tr>

                                {{-- Row 3: Remaining Unreviewed (if any) --}}
                                @if ($grid['remaining_count'] > 0)
                                    <tr class="hrppn-total-remaining">
                                        <td colspan="4" class="hrppn-sticky-col hrppn-sticky-edge hrppn-total-label">
                                            ! {{ __('hrppn.payroll_review.totals.remaining', ['count' => $grid['remaining_count']]) }}
                                        </td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['new_basic_sen']) }}</td>
                                        @foreach ($earnCols as $col)
                                            <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['earnings'][$col['code']] ?? 0) }}</td>
                                        @endforeach
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['total_allowances_all_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['gross_salary_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['epf_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['socso_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['eis_employee_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['pcb_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['zakat_sen']) }}</td>
                                        @foreach ($dedCols as $col)
                                            <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['deductions'][$col['code']] ?? 0) }}</td>
                                        @endforeach
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['total_deductions_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['net_salary_sen']) }}</td>
                                        <td class="hrppn-num">{{ $fmtTotal($grid['remaining_totals']['total_employer_cost_sen']) }}</td>
                                        <td></td>
                                    </tr>
                                @endif
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>

    {{-- Modal: Finalize / Approve with Overlooked Issues Checklist --}}
    @if ($showFinalizeModal && $run !== null && $grid !== null && $issues !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                            {{ __('hrppn.payroll_review.finalize.heading') }}
                        </h3>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ $run->period_label }} — {{ $grid['reviewed_count'] }} / {{ $grid['all_rows_count'] }} staf disemak
                        </p>
                    </div>
                    <button type="button" wire:click="closeFinalizeModal" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-slate-800">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                {{-- Totals Summary Box --}}
                <div class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-2.5 dark:border-white/10 dark:bg-gray-800/60">
                        <div class="text-[11px] text-gray-500">{{ __('hrppn.relations.payroll_items.basic_salary') }}</div>
                        <div class="mt-0.5 text-sm font-bold tabular-nums">{{ $fmtTotal($grid['grand_totals']['new_basic_sen']) }}</div>
                    </div>
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-2.5 dark:border-white/10 dark:bg-gray-800/60">
                        <div class="text-[11px] text-gray-500">{{ __('hrppn.payroll_review.columns.total_allowances') }}</div>
                        <div class="mt-0.5 text-sm font-bold tabular-nums">{{ $fmtTotal($grid['grand_totals']['total_allowances_all_sen']) }}</div>
                    </div>
                    <div class="rounded-lg border border-rose-200 bg-rose-50 p-2.5 dark:border-rose-800/60 dark:bg-rose-950/30">
                        <div class="text-[11px] text-rose-700 dark:text-rose-300">{{ __('hrppn.payroll_review.columns.total_deductions') }}</div>
                        <div class="mt-0.5 text-sm font-bold tabular-nums text-rose-800 dark:text-rose-200">{{ $fmtTotal($grid['grand_totals']['total_deductions_sen']) }}</div>
                    </div>
                    <div class="rounded-lg border border-emerald-300 bg-emerald-100/80 p-2.5 dark:border-emerald-700 dark:bg-emerald-900/40">
                        <div class="text-[11px] font-semibold text-emerald-800 dark:text-emerald-200">{{ __('hrppn.relations.payroll_items.net_pay') }}</div>
                        <div class="mt-0.5 text-sm font-extrabold tabular-nums text-emerald-950 dark:text-white">{{ $fmtTotal($grid['grand_totals']['net_salary_sen']) }}</div>
                    </div>
                </div>

                {{-- Blocking Alert: Unticked Staff --}}
                @if (count($issues['unreviewed_items']) > 0)
                    <div class="mt-4 rounded-xl border border-rose-300 bg-rose-50 p-3.5 text-xs text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
                        <div class="flex items-center justify-between gap-2">
                            <strong>{{ __('hrppn.payroll_review.finalize.blocked_unreviewed', ['count' => count($issues['unreviewed_items'])]) }}</strong>
                            <button type="button" wire:click="filterTo('unreviewed')" class="rounded bg-rose-700 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-rose-800">
                                {{ __('hrppn.payroll_review.actions.show_unreviewed') }}
                            </button>
                        </div>
                        <ul class="mt-2 max-h-32 list-disc space-y-0.5 overflow-y-auto pl-5">
                            @foreach ($issues['unreviewed_items'] as $u)
                                <li><strong>{{ $u['staff_no'] }}</strong> — {{ $u['employee_name'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Non-blocking Warnings --}}
                @if ($issues['has_warnings'])
                    <div class="mt-3 space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                        <div class="font-bold">{{ __('hrppn.payroll_review.finalize.warnings_heading') }}</div>

                        @if (count($issues['terminated_in_run']) > 0)
                            <div>
                                <strong>{{ __('hrppn.payroll_review.alerts.terminated_title') }}:</strong>
                                {{ collect($issues['terminated_in_run'])->map(fn ($t) => "{$t['staff_no']} {$t['employee_name']} ({$t['status_label']})")->implode(', ') }}
                            </div>
                        @endif

                        @if (count($issues['missing_active_staff']) > 0)
                            <div>
                                <strong>{{ __('hrppn.payroll_review.alerts.missing_active_title') }}:</strong>
                                {{ collect($issues['missing_active_staff'])->map(fn ($m) => "{$m['staff_no']} {$m['employee_name']}")->implode(', ') }}
                            </div>
                        @endif

                        @if (count($issues['zero_net_items']) > 0)
                            <div>
                                <strong>{{ __('hrppn.payroll_review.alerts.zero_net', ['count' => count($issues['zero_net_items'])]) }}:</strong>
                                {{ collect($issues['zero_net_items'])->map(fn ($z) => "{$z['staff_no']} {$z['employee_name']}")->implode(', ') }}
                            </div>
                        @endif

                        @if (count($issues['min_wage_items']) > 0)
                            <div>
                                <strong>{{ __('hrppn.payroll_review.alerts.min_wage', ['count' => count($issues['min_wage_items'])]) }}:</strong>
                                {{ collect($issues['min_wage_items'])->map(fn ($mw) => "{$mw['staff_no']} {$mw['employee_name']}")->implode(', ') }}
                            </div>
                        @endif
                    </div>
                @endif

                <div class="mt-4">
                    <label class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 p-2.5 text-xs text-gray-700 dark:border-white/10 dark:bg-gray-800/60 dark:text-gray-300">
                        <input type="checkbox" wire:model="lockAfterApprove" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500" />
                        <span>
                            <strong>{{ __('hrppn.payroll_review.finalize.lock_after_label') }}</strong>
                            <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.payroll_review.finalize.lock_after_hint') }}</span>
                        </span>
                    </label>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <x-filament::button wire:click="closeFinalizeModal" color="gray" size="sm">
                        {{ __('hrppn.common.cancel') }}
                    </x-filament::button>
                    <x-filament::button
                        wire:click="approveRun"
                        color="success"
                        size="sm"
                        icon="heroicon-o-check-circle"
                        :disabled="$issues['has_blocking']"
                    >
                        {{ __('hrppn.payroll_review.actions.confirm_approve') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Create New Month Payroll Run --}}
    @if ($showCreateRunModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                    {{ __('hrppn.payroll_review.actions.new_month') }}
                </h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('hrppn.payroll_review.helpers.new_month_desc') }}
                </p>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.resources.payroll_run.fields.year') }}
                        </label>
                        <input type="number" min="2020" max="2050" wire:model.live="newRunYear" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.resources.payroll_run.fields.month') }}
                        </label>
                        <select wire:model.live="newRunMonth" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            @foreach ($this->getMonthOptions() as $mVal => $mLabel)
                                <option value="{{ $mVal }}">{{ $mLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.resources.payroll_run.fields.run_type') }}
                        </label>
                        <select wire:model="newRunType" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            @foreach ($this->getRunTypeOptions() as $tVal => $tLabel)
                                <option value="{{ $tVal }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.resources.payroll_run.fields.pay_date') }}
                        </label>
                        <input type="date" wire:model="newRunPayDate" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <x-filament::button wire:click="closeCreateRunModal" color="gray" size="sm">
                        {{ __('hrppn.common.cancel') }}
                    </x-filament::button>
                    <x-filament::button wire:click="createMonthRun" color="primary" size="sm" icon="heroicon-o-plus">
                        {{ __('hrppn.payroll_review.actions.create_and_open') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Claim Details & Receipts Popup --}}
    @if ($showClaimsModal)
        @php $modalClaims = $this->getClaimsForModal(); @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">
                            Butiran Tuntutan — {{ $claimsStaffLabel }}
                        </h3>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ $modalClaims->count() }} tuntutan diluluskan dalam pemprosesan gaji ini
                        </p>
                    </div>
                    <button type="button" wire:click="closeClaimsModal" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                @if ($modalClaims->isEmpty())
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500 dark:border-white/15 dark:bg-gray-800/50">
                        Tiada butiran tuntutan dijumpai.
                    </div>
                @else
                    <div class="space-y-5">
                        @foreach ($modalClaims as $modalClaim)
                            <div class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <div class="text-sm font-bold text-gray-900 dark:text-white">
                                        {{ $modalClaim->claim_no }} — {{ $modalClaim->title }}
                                    </div>
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                        {{ \App\Support\MoneyHelper::formatCents((int) $modalClaim->total_amount_sen) }}
                                    </span>
                                </div>
                                @include('filament.claims.partials.claim-items-modal', ['claim' => $modalClaim])
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 flex justify-end">
                    <x-filament::button wire:click="closeClaimsModal" color="gray" size="sm">
                        {{ __('hrppn.common.close') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Overtime Details Popup --}}
    @if ($showOvertimeModal)
        @php $modalOvertimes = $this->getOvertimeForModal(); @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="max-h-[88vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">
                            Butiran Kerja Lebih Masa (OT) — {{ $overtimeStaffLabel }}
                        </h3>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ $modalOvertimes->count() }} permohonan OT diluluskan dalam pemprosesan gaji ini
                        </p>
                    </div>
                    <button type="button" wire:click="closeOvertimeModal" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                @if ($modalOvertimes->isEmpty())
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500 dark:border-white/15 dark:bg-gray-800/50">
                        Tiada butiran OT dijumpai.
                    </div>
                @else
                    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 text-[11px] uppercase text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                <tr>
                                    <th class="px-3 py-2">Tarikh Kerja</th>
                                    <th class="px-3 py-2">Jenis Hari</th>
                                    <th class="px-3 py-2 text-right">Jam</th>
                                    <th class="px-3 py-2 text-right">Amaun</th>
                                    <th class="px-3 py-2">Sebab / Lampiran</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($modalOvertimes as $ot)
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-2 font-medium text-gray-800 dark:text-gray-100">
                                            {{ $ot->work_date?->format('d/m/Y') }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2">
                                            <x-filament::badge :color="$ot->day_type->getColor()" size="sm">
                                                {{ $ot->day_type->getLabel() }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">
                                            {{ number_format((float) $ot->hours, 2) }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right font-bold tabular-nums text-emerald-700 dark:text-emerald-400">
                                            {{ \App\Support\MoneyHelper::formatCents((int) $ot->calculated_amount_sen) }}
                                        </td>
                                        <td class="px-3 py-2 text-gray-600 dark:text-gray-300">
                                            <div>{{ $ot->reason ?: '—' }}</div>
                                            @if ($ot->attachmentSignedUrl())
                                                <a href="{{ $ot->attachmentSignedUrl() }}" target="_blank" class="mt-0.5 inline-block text-[11px] font-semibold text-primary-600 hover:underline dark:text-primary-400">
                                                    Lihat Lampiran
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-4 flex justify-end">
                    <x-filament::button wire:click="closeOvertimeModal" color="gray" size="sm">
                        {{ __('hrppn.common.close') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Breakdown --}}
    @if ($showBreakdownModal)
        @php $bdItem = $this->getBreakdownItem(); @endphp
        @if ($bdItem !== null)
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
                <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">
                            {{ $bdItem->staff_no }} — {{ $bdItem->employee_name }}
                        </h3>
                        <button type="button" wire:click="closeBreakdown" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800">
                            <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                        </button>
                    </div>
                    @include('filament.resources.payroll-runs.item-breakdown-modal', ['item' => $bdItem])
                </div>
            </div>
        @endif
    @endif

    {{-- Modal: Review Note --}}
    @if ($showNoteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                    {{ __('hrppn.payroll_review.actions.add_note') }}
                </h3>
                <p class="mt-0.5 text-xs text-gray-500">{{ $noteItemLabel }}</p>
                <textarea
                    wire:model="noteText"
                    rows="3"
                    placeholder="{{ __('hrppn.payroll_review.fields.note_placeholder') }}"
                    class="mt-3 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                ></textarea>
                <div class="mt-4 flex justify-end gap-2">
                    <x-filament::button wire:click="closeNoteModal" color="gray" size="sm">
                        {{ __('hrppn.common.cancel') }}
                    </x-filament::button>
                    @if (! $isLocked)
                        <x-filament::button wire:click="saveReviewNote" color="primary" size="sm">
                            {{ __('hrppn.common.save') }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Salary Increment History Popup --}}
    @if ($showHistoryModal)
        @php $historyRows = $this->getHistoryModalEntries(); @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="max-h-[88vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="flex items-center gap-2 text-base font-bold text-gray-900 dark:text-white">
                            <x-filament::icon icon="heroicon-o-clock" class="h-5 w-5 text-blue-600 dark:text-blue-400" />
                            {{ __('hrppn.payroll_review.history.heading') }}
                        </h3>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $historyStaffLabel }}</p>
                    </div>
                    <button type="button" wire:click="closeHistoryModal" class="rounded-lg p-1 text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                @if ($historyRows->isEmpty())
                    <div class="mt-4 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500 dark:border-white/15 dark:bg-gray-800/50 dark:text-gray-400">
                        {{ __('hrppn.payroll_review.history.empty') }}
                    </div>
                @else
                    <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 text-[11px] uppercase text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                <tr>
                                    <th class="px-3 py-2">{{ __('hrppn.relations.salary_histories.effective_date') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('hrppn.relations.salary_histories.old_amount') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('hrppn.payroll_review.columns.increment') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('hrppn.relations.salary_histories.new_amount') }}</th>
                                    <th class="px-3 py-2">{{ __('hrppn.relations.salary_histories.reason') }}</th>
                                    <th class="px-3 py-2">{{ __('hrppn.common.notes') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($historyRows as $h)
                                    @php
                                        $diffSen = (int) $h->new_amount_sen - (int) $h->old_amount_sen;
                                        $pct = $h->old_amount_sen > 0 ? round(($diffSen / $h->old_amount_sen) * 100, 1) : null;
                                    @endphp
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-2 font-medium text-gray-800 dark:text-gray-100">
                                            {{ $h->effective_date->format('d/m/Y') }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-gray-600 dark:text-gray-300">
                                            {{ \App\Support\MoneyHelper::formatCents((int) $h->old_amount_sen) }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-semibold {{ $diffSen >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                            {{ $diffSen >= 0 ? '+' : '-' }}{{ \App\Support\MoneyHelper::formatCents(abs($diffSen)) }}
                                            @if ($pct !== null)
                                                <div class="text-[10px] font-normal">({{ $diffSen >= 0 ? '+' : '' }}{{ $pct }}%)</div>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-bold text-gray-900 dark:text-white">
                                            {{ \App\Support\MoneyHelper::formatCents((int) $h->new_amount_sen) }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-gray-700 dark:text-gray-300">
                                            {{ $h->reason->getLabel() }}
                                        </td>
                                        <td class="px-3 py-2 text-gray-500 dark:text-gray-400">
                                            {{ $h->notes ?: '—' }}
                                            @if ($h->creator)
                                                <div class="text-[10px] text-gray-400">{{ $h->creator->name }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-between gap-2">
                    <x-filament::button wire:click="closeHistoryModal" color="gray" size="sm">
                        {{ __('hrppn.common.close') }}
                    </x-filament::button>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button
                            tag="a"
                            :href="$this->getSalaryIncrementsUrl()"
                            color="gray"
                            size="sm"
                            outlined
                            icon="heroicon-o-arrow-trending-up"
                        >
                            {{ __('hrppn.salary_increments.nav_label') }}
                        </x-filament::button>
                        @if ($canEdit)
                            <x-filament::button wire:click="openIncrementFromHistory" color="success" size="sm" icon="heroicon-o-plus">
                                {{ __('hrppn.payroll_review.actions.add_increment_detailed') }}
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Update Increment / Basic Salary --}}
    @if ($showIncrementModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-5 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                    {{ __('hrppn.payroll_review.actions.edit_increment') }}
                </h3>
                <p class="mt-0.5 text-xs text-gray-500">{{ $incrementItemLabel }}</p>
                <p class="mt-2 rounded-lg bg-amber-50 px-2.5 py-1.5 text-[11px] text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                    {{ __('hrppn.payroll_review.helpers.increment_resets_tick') }}
                </p>

                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.resources.payroll_run.fields.increment_mode') }}
                        </label>
                        <select wire:model.live="incrementMode" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            <option value="fixed_rm">{{ __('hrppn.resources.payroll_run.increment_modes.fixed_rm') }}</option>
                            <option value="percent">{{ __('hrppn.resources.payroll_run.increment_modes.percent') }}</option>
                            <option value="new_salary">{{ __('hrppn.resources.payroll_run.increment_modes.new_salary') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ $incrementMode === 'percent' ? '%' : 'RM' }}
                        </label>
                        <input type="number" step="0.01" min="0.01" wire:model="incrementValue" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                        @error('incrementValue') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.relations.salary_histories.reason') }}
                        </label>
                        <select wire:model="incrementReason" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            @foreach ($this->getIncrementReasonOptions() as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.relations.salary_histories.effective_date') }}
                        </label>
                        <input type="date" wire:model="incrementEffectiveDate" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300">
                            <input type="checkbox" wire:model="incrementGenerateArrears" class="rounded border-gray-300 text-primary-600" />
                            <span>{{ __('hrppn.resources.payroll_run.fields.generate_arrears') }}</span>
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            {{ __('hrppn.common.notes') }}
                        </label>
                        <textarea wire:model="incrementNotes" rows="2" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white"></textarea>
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <x-filament::button wire:click="closeIncrementModal" color="gray" size="sm">
                        {{ __('hrppn.common.cancel') }}
                    </x-filament::button>
                    <x-filament::button wire:click="saveIncrement" color="success" size="sm">
                        {{ __('hrppn.common.save') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
