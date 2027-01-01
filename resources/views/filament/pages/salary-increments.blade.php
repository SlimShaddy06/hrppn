<x-filament-panels::page>
    @php
        $fmtTotal = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
    @endphp

    <div class="space-y-4">
        {{-- Intro Note --}}
        <div class="rounded-xl border border-blue-200 bg-blue-50/80 px-4 py-2.5 text-xs text-blue-900 dark:border-blue-800/60 dark:bg-blue-950/30 dark:text-blue-200">
            <strong>{{ __('hrppn.salary_increments.note_title') }}</strong>
            {{ __('hrppn.salary_increments.note_body') }}
        </div>

        {{-- Top Controls: Effective Date, Reason, Uniform Fill --}}
        <div class="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm lg:grid-cols-12 dark:border-white/10 dark:bg-gray-900">
            <div class="lg:col-span-3">
                <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                    {{ __('hrppn.relations.salary_histories.reason') }}
                </label>
                <select wire:model="reason" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-white/15 dark:bg-gray-800 dark:text-white">
                    @foreach ($reasonOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                    {{ __('hrppn.relations.salary_histories.effective_date') }}
                </label>
                <input type="date" wire:model.live="effectiveDate" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-white/15 dark:bg-gray-800 dark:text-white" />
            </div>

            <div class="lg:col-span-4">
                <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                    {{ __('hrppn.salary_increments.fields.uniform_fill') }}
                </label>
                <div class="flex gap-2">
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model="uniformInput"
                        wire:keydown.enter="applyUniformToShown"
                        placeholder="{{ __('hrppn.salary_increments.fields.uniform_placeholder') }}"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                    />
                    <x-filament::button wire:click="applyUniformToShown" color="gray" size="sm" outlined>
                        {{ __('hrppn.salary_increments.actions.fill_all') }}
                    </x-filament::button>
                </div>
            </div>

            <div class="flex items-end lg:col-span-3">
                <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300">
                    <input type="checkbox" wire:model="generateArrears" class="mt-0.5 rounded border-gray-300 text-emerald-600" />
                    <span>{{ __('hrppn.salary_increments.fields.generate_arrears') }}</span>
                </label>
            </div>
        </div>

        {{-- Filter & Live Action Bar --}}
        <div class="flex flex-col gap-2.5 rounded-xl border border-gray-200 bg-white p-3 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-wrap items-center gap-2">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('hrppn.payroll_review.filters.search_placeholder') }}"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 sm:w-56 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                />
                <select
                    wire:model.live="departmentFilter"
                    class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                >
                    <option value="">{{ __('hrppn.payroll_review.filters.all_departments') }}</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept }}">{{ $dept }}</option>
                    @endforeach
                </select>

                <select
                    wire:model.live="monthFilter"
                    class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-800 dark:text-white"
                >
                    <option value="">{{ __('hrppn.salary_increments.filters.all_months') }}</option>
                    <option value="due">
                        {{ __('hrppn.salary_increments.filters.due_effective_month', ['month' => $effectiveMonthLabel, 'count' => $dueCount]) }}
                    </option>
                    @foreach ($monthOptions as $mNum => $mLabel)
                        <option value="{{ $mNum }}">
                            {{ $mLabel }} ({{ $monthCounts[$mNum] ?? 0 }})
                        </option>
                    @endforeach
                </select>

                <button
                    type="button"
                    wire:click="$set('monthFilter', '{{ $monthFilter === 'due' ? '' : 'due' }}')"
                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[11px] font-semibold transition {{ $monthFilter === 'due' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' }}"
                >
                    <span>{{ __('hrppn.salary_increments.filters.due_chip', ['month' => $effectiveMonthLabel, 'count' => $dueCount]) }}</span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($preview['count'] > 0)
                    <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                        {{ __('hrppn.salary_increments.summary_chip', [
                            'count' => $preview['count'],
                            'total' => $fmtTotal($preview['increment_total_sen']),
                        ]) }}
                    </span>

                    <x-filament::button wire:click="clearAllInputs" color="gray" size="xs" outlined>
                        {{ __('hrppn.salary_increments.actions.clear') }}
                    </x-filament::button>
                @endif

                <x-filament::button
                    wire:click="openConfirmModal"
                    color="success"
                    size="sm"
                    icon="heroicon-o-check-badge"
                >
                    {{ __('hrppn.salary_increments.actions.review_and_save') }}
                </x-filament::button>
            </div>
        </div>

        {{-- Excel-Style Salary Increment Table --}}
        <div class="overflow-x-auto rounded-xl border border-slate-300 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <table class="hrppn-excel-table">
                <thead>
                    <tr class="hrppn-excel-group-row">
                        <th class="hrppn-th-neutral text-center" style="width: 48px;">Tick</th>
                        <th class="hrppn-th-neutral text-left">{{ __('hrppn.relations.payroll_items.staff_no') }}</th>
                        <th class="hrppn-th-neutral text-left">{{ __('hrppn.relations.payroll_items.employee_name') }}</th>
                        <th class="hrppn-th-neutral text-left">{{ __('hrppn.resources.employment.fields.department') }}</th>
                        <th class="hrppn-th-neutral text-center">{{ __('hrppn.salary_increments.columns.appointment_month') }}</th>
                        <th class="hrppn-th-basic text-right">{{ __('hrppn.payroll_review.columns.old_basic') }}</th>
                        <th class="hrppn-th-earn text-right">{{ __('hrppn.salary_increments.columns.increment_input') }}</th>
                        <th class="hrppn-th-net text-right">{{ __('hrppn.payroll_review.columns.new_basic') }}</th>
                        <th class="hrppn-th-neutral text-center">{{ __('hrppn.salary_increments.columns.history') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $empId = $row['employment_id'];
                            $oldSen = $row['current_basic_sen'];
                            $rawInput = $inputs[$empId] ?? '';
                            $isChecked = $selected[$empId] ?? true;
                        @endphp
                        <tr
                            wire:key="inc-row-{{ $empId }}"
                            class="{{ $row['is_due_this_month'] ? 'hrppn-row-reviewed' : '' }}"
                            x-data="{
                                oldSen: {{ $oldSen }},
                                rawVal: @js($rawInput),
                                calc() {
                                    const s = String(this.rawVal || '').replace(/[,RMrm+\s]/g, '');
                                    if (!s) return 0;
                                    const isPct = s.endsWith('%');
                                    const n = parseFloat(isPct ? s.slice(0, -1) : s);
                                    if (!isFinite(n) || n <= 0) return 0;
                                    return isPct ? Math.round((this.oldSen * (n * 100)) / 10000) : Math.round(n * 100);
                                },
                                fmt(sen) {
                                    return 'RM ' + (sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                }
                            }"
                        >
                            <td class="text-center">
                                <input
                                    type="checkbox"
                                    wire:model.live="selected.{{ $empId }}"
                                    class="h-4 w-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                                />
                            </td>
                            <td class="whitespace-nowrap font-semibold text-gray-800 dark:text-gray-100">
                                {{ $row['staff_no'] }}
                            </td>
                            <td>
                                <a href="{{ $this->getStaffProfileUrl($empId) }}" target="_blank" class="font-semibold text-gray-900 hover:text-primary-600 hover:underline dark:text-white">
                                    {{ $row['employee_name'] }}
                                </a>
                                <div class="text-[10px] text-gray-500 dark:text-gray-400">{{ $row['position_name'] }}</div>
                            </td>
                            <td class="text-gray-600 dark:text-gray-300">{{ $row['department_name'] }}</td>
                            <td class="whitespace-nowrap text-center">
                                <div class="text-[11px] font-medium text-gray-800 dark:text-gray-100">
                                    {{ $row['joined_at_display'] }}
                                </div>
                                @if ($row['appointment_month'] !== null)
                                    <span class="mt-0.5 inline-flex items-center rounded-full px-2 py-px text-[10px] font-semibold {{ $row['is_due_this_month'] ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">
                                        {{ $row['appointment_month_label'] }}
                                    </span>
                                @endif
                            </td>
                            <td class="hrppn-num font-medium text-gray-800 dark:text-gray-100">
                                {{ $fmtTotal($oldSen) }}
                            </td>
                            <td class="hrppn-num" style="min-width: 140px;">
                                <input
                                    type="text"
                                    inputmode="decimal"
                                    x-model="rawVal"
                                    wire:model.blur="inputs.{{ $empId }}"
                                    placeholder="+RM / %"
                                    class="w-28 rounded border border-slate-300 bg-white px-2 py-1 text-right text-xs tabular-nums text-gray-900 placeholder:text-gray-400 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 dark:border-slate-600 dark:bg-slate-800 dark:text-white"
                                />
                            </td>
                            <td class="hrppn-num font-bold">
                                <span
                                    x-show="calc() > 0 && {{ $isChecked ? 'true' : 'false' }}"
                                    x-text="fmt(oldSen + calc())"
                                    class="text-emerald-700 dark:text-emerald-400"
                                ></span>
                                <span
                                    x-show="calc() === 0 || !{{ $isChecked ? 'true' : 'false' }}"
                                    class="font-normal text-gray-400"
                                >—</span>
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <button
                                    type="button"
                                    wire:click="openHistoryModal({{ $empId }})"
                                    class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300"
                                >
                                    <x-filament::icon icon="heroicon-o-clock" class="h-3 w-3" />
                                    <span>{{ $row['history_count'] }}</span>
                                </button>
                                @if ($row['last_increment_date'])
                                    <div class="mt-0.5 text-[9.5px] text-gray-500 dark:text-gray-400">
                                        {{ $row['last_increment_date'] }}
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-xs text-gray-500">
                                {{ __('hrppn.payroll_review.empty.no_filter_matches') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="hrppn-total-grand">
                        <td colspan="5" class="text-left">
                            Σ {{ __('hrppn.salary_increments.totals.selected_label', ['count' => $preview['count']]) }}
                        </td>
                        <td class="hrppn-num">{{ $fmtTotal($preview['old_total_sen']) }}</td>
                        <td class="hrppn-num text-emerald-700 dark:text-emerald-400">
                            {{ ($preview['increment_total_sen'] > 0 ? '+' : '').$fmtTotal($preview['increment_total_sen']) }}
                        </td>
                        <td class="hrppn-num text-emerald-800 dark:text-emerald-300">{{ $fmtTotal($preview['new_total_sen']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Modal: Confirm Save Increments --}}
    @if ($showConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="max-h-[88vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{ __('hrppn.salary_increments.confirm.heading') }}
                </h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('hrppn.salary_increments.confirm.subheading', [
                        'count' => $preview['count'],
                        'date' => \Carbon\CarbonImmutable::parse($effectiveDate)->format('d/m/Y'),
                    ]) }}
                </p>

                <div class="mt-4 grid grid-cols-3 gap-2.5">
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-2.5 dark:border-white/10 dark:bg-gray-800/60">
                        <div class="text-[11px] text-gray-500">{{ __('hrppn.payroll_review.columns.old_basic') }}</div>
                        <div class="mt-0.5 text-sm font-bold tabular-nums">{{ $fmtTotal($preview['old_total_sen']) }}</div>
                    </div>
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-2.5 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                        <div class="text-[11px] text-emerald-700 dark:text-emerald-300">{{ __('hrppn.payroll_review.kpi.total_increment') }}</div>
                        <div class="mt-0.5 text-sm font-bold tabular-nums text-emerald-800 dark:text-emerald-200">+{{ $fmtTotal($preview['increment_total_sen']) }}</div>
                    </div>
                    <div class="rounded-lg border border-emerald-300 bg-emerald-100/80 p-2.5 dark:border-emerald-700 dark:bg-emerald-900/40">
                        <div class="text-[11px] font-semibold text-emerald-800 dark:text-emerald-200">{{ __('hrppn.payroll_review.columns.new_basic') }}</div>
                        <div class="mt-0.5 text-sm font-extrabold tabular-nums text-emerald-950 dark:text-white">{{ $fmtTotal($preview['new_total_sen']) }}</div>
                    </div>
                </div>

                @if (count($preview['off_cycle_items']) > 0)
                    <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                        <strong>{{ __('hrppn.salary_increments.confirm.off_cycle_warning', [
                            'count' => count($preview['off_cycle_items']),
                            'month' => $effectiveMonthLabel,
                        ]) }}</strong>
                        <div class="mt-1">
                            {{ collect($preview['off_cycle_items'])->map(fn ($o) => "{$o['staff_no']} {$o['employee_name']} ({$o['appointment_month_label']})")->implode(', ') }}
                        </div>
                    </div>
                @endif

                <div class="mt-4 max-h-52 overflow-y-auto rounded-lg border border-gray-200 dark:border-white/10">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-100 text-[10.5px] uppercase text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                            <tr>
                                <th class="px-3 py-1.5">{{ __('hrppn.relations.payroll_items.employee_name') }}</th>
                                <th class="px-3 py-1.5 text-right">{{ __('hrppn.payroll_review.columns.old_basic') }}</th>
                                <th class="px-3 py-1.5 text-right">{{ __('hrppn.payroll_review.columns.increment') }}</th>
                                <th class="px-3 py-1.5 text-right">{{ __('hrppn.payroll_review.columns.new_basic') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                            @foreach ($preview['items'] as $pItem)
                                <tr>
                                    <td class="px-3 py-1.5"><strong>{{ $pItem['staff_no'] }}</strong> — {{ $pItem['employee_name'] }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums">{{ $fmtTotal($pItem['old_sen']) }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums font-semibold text-emerald-700 dark:text-emerald-400">+{{ $fmtTotal($pItem['diff_sen']) }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums font-bold">{{ $fmtTotal($pItem['new_sen']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-3">
                    <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                        {{ __('hrppn.common.notes') }}
                    </label>
                    <input type="text" wire:model="notes" placeholder="{{ __('hrppn.salary_increments.fields.notes_placeholder') }}" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <x-filament::button wire:click="closeConfirmModal" color="gray" size="sm">
                        {{ __('hrppn.common.cancel') }}
                    </x-filament::button>
                    <x-filament::button wire:click="saveIncrements" color="success" size="sm" icon="heroicon-o-check-circle">
                        {{ __('hrppn.salary_increments.actions.confirm_save') }}
                    </x-filament::button>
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
                                            {{ $fmtTotal((int) $h->old_amount_sen) }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-semibold {{ $diffSen >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                            {{ $diffSen >= 0 ? '+' : '-' }}{{ $fmtTotal(abs($diffSen)) }}
                                            @if ($pct !== null)
                                                <div class="text-[10px] font-normal">({{ $diffSen >= 0 ? '+' : '' }}{{ $pct }}%)</div>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums font-bold text-gray-900 dark:text-white">
                                            {{ $fmtTotal((int) $h->new_amount_sen) }}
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

                <div class="mt-4 flex justify-end">
                    <x-filament::button wire:click="closeHistoryModal" color="gray" size="sm">
                        {{ __('hrppn.common.close') }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
