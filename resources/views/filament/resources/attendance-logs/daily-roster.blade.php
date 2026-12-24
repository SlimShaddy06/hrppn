<div class="space-y-4">
    {{-- View Mode Switcher --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-2xs dark:border-white/10 dark:bg-slate-900">
            <button
                type="button"
                wire:click="setActiveView('daily')"
                @class([
                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition',
                    'bg-primary-600 text-white shadow-2xs' => $activeView === 'daily',
                    'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/5' => $activeView !== 'daily',
                ])
            >
                <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4" />
                <span>{{ __('hrppn.resources.attendance_log.views.daily') }}</span>
            </button>

            <button
                type="button"
                wire:click="setActiveView('logs')"
                @class([
                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition',
                    'bg-primary-600 text-white shadow-2xs' => $activeView === 'logs',
                    'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/5' => $activeView !== 'logs',
                ])
            >
                <x-filament::icon icon="heroicon-o-table-cells" class="h-4 w-4" />
                <span>{{ __('hrppn.resources.attendance_log.views.logs') }}</span>
            </button>
        </div>

        @if ($activeView === 'daily' && ($isRestDay || $holidayName))
            <div class="inline-flex items-center gap-1.5 rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-200">
                <x-filament::icon icon="heroicon-o-information-circle" class="h-4 w-4" />
                <span>
                    {{ $holidayName ? __('hrppn.resources.attendance_log.daily.holiday_badge', ['name' => $holidayName]) : __('hrppn.resources.attendance_log.daily.rest_day_badge') }}
                </span>
            </div>
        @endif
    </div>

    @if ($activeView === 'daily')
        {{-- Summary KPI Strip (Clickable Quick Filters) --}}
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
            <button
                type="button"
                wire:click="filterByStatus('')"
                @class([
                    'rounded-lg border p-3 text-left transition',
                    'border-primary-500 bg-primary-50/70 ring-1 ring-primary-500/30 dark:border-sky-400 dark:bg-sky-950/30' => $this->selectedStatus === '',
                    'border-slate-200 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-slate-900' => $this->selectedStatus !== '',
                ])
            >
                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.resources.attendance_log.stats.total_staff') }}
                </div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-slate-800 dark:text-white">
                    {{ $stats['total'] }}
                </div>
            </button>

            <button
                type="button"
                wire:click="filterByStatus('checked_in')"
                @class([
                    'rounded-lg border p-3 text-left transition',
                    'border-emerald-500 bg-emerald-50/70 ring-1 ring-emerald-500/30 dark:border-emerald-400 dark:bg-emerald-950/30' => $this->selectedStatus === 'checked_in',
                    'border-slate-200 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-slate-900' => $this->selectedStatus !== 'checked_in',
                ])
            >
                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.resources.attendance_log.stats.checked_in') }}
                </div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-emerald-600 dark:text-emerald-400">
                    {{ $stats['checked_in'] }}
                </div>
            </button>

            <button
                type="button"
                wire:click="filterByStatus('late')"
                @class([
                    'rounded-lg border p-3 text-left transition',
                    'border-amber-500 bg-amber-50/70 ring-1 ring-amber-500/30 dark:border-amber-400 dark:bg-amber-950/30' => $this->selectedStatus === 'late',
                    'border-slate-200 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-slate-900' => $this->selectedStatus !== 'late',
                ])
            >
                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.resources.attendance_log.stats.late') }}
                </div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-amber-600 dark:text-amber-400">
                    {{ $stats['late'] }}
                </div>
            </button>

            <button
                type="button"
                wire:click="filterByStatus('on_leave')"
                @class([
                    'rounded-lg border p-3 text-left transition',
                    'border-sky-500 bg-sky-50/70 ring-1 ring-sky-500/30 dark:border-sky-400 dark:bg-sky-950/30' => $this->selectedStatus === 'on_leave',
                    'border-slate-200 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-slate-900' => $this->selectedStatus !== 'on_leave',
                ])
            >
                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.resources.attendance_log.stats.on_leave') }}
                </div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-sky-600 dark:text-sky-400">
                    {{ $stats['on_leave'] }}
                </div>
            </button>

            <button
                type="button"
                wire:click="filterByStatus('not_checked_in')"
                @class([
                    'col-span-2 rounded-lg border p-3 text-left transition sm:col-span-1',
                    'border-rose-500 bg-rose-50 ring-1 ring-rose-500/30 dark:border-rose-400 dark:bg-rose-950/40' => $this->selectedStatus === 'not_checked_in',
                    'border-rose-200 bg-rose-50/40 hover:border-rose-300 dark:border-rose-500/20 dark:bg-slate-900' => $this->selectedStatus !== 'not_checked_in' && $stats['not_checked_in'] > 0,
                    'border-slate-200 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-slate-900' => $this->selectedStatus !== 'not_checked_in' && $stats['not_checked_in'] === 0,
                ])
            >
                <div class="text-[11px] font-semibold uppercase tracking-wide text-rose-600 dark:text-rose-400">
                    {{ __('hrppn.resources.attendance_log.stats.not_checked_in') }}
                </div>
                <div class="mt-1 text-xl font-extrabold tabular-nums text-rose-600 dark:text-rose-400">
                    {{ $stats['not_checked_in'] }}
                </div>
            </button>
        </div>

        {{-- Filter & Date Bar --}}
        <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs dark:border-white/10 dark:bg-slate-900">
            <div class="grid grid-cols-1 gap-2.5 md:grid-cols-12 md:items-end">
                <div class="md:col-span-4">
                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                        {{ __('hrppn.resources.attendance_log.fields.work_date') }}
                        <span class="font-normal text-slate-400">({{ $date->locale(app()->getLocale())->translatedFormat('l, d/m/Y') }})</span>
                    </label>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            wire:click="previousDay"
                            title="{{ __('hrppn.resources.attendance_log.daily.prev_day') }}"
                            class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-white/15 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-white/10"
                        >
                            &lsaquo;
                        </button>
                        <input
                            type="date"
                            wire:model.live="selectedDate"
                            class="h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-slate-800 dark:text-white"
                        />
                        <button
                            type="button"
                            wire:click="nextDay"
                            title="{{ __('hrppn.resources.attendance_log.daily.next_day') }}"
                            class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-white/15 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-white/10"
                        >
                            &rsaquo;
                        </button>
                        @if (! $isToday)
                            <button
                                type="button"
                                wire:click="goToday"
                                class="inline-flex h-9 shrink-0 items-center rounded-lg border border-primary-300 bg-primary-50 px-2.5 text-xs font-semibold text-primary-700 hover:bg-primary-100 dark:border-sky-500/30 dark:bg-sky-950/40 dark:text-sky-300"
                            >
                                {{ __('hrppn.resources.attendance_log.daily.today') }}
                            </button>
                        @endif
                    </div>
                </div>

                <div class="md:col-span-3">
                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                        {{ __('hrppn.resources.attendance_log.fields.department') }}
                    </label>
                    <select
                        wire:model.live="selectedDepartment"
                        class="h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-slate-800 dark:text-white"
                    >
                        <option value="">{{ __('hrppn.resources.attendance_log.daily.all_departments') }}</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->getKey() }}">{{ $dept->localized_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                        {{ __('hrppn.resources.attendance_log.fields.status') }}
                    </label>
                    <select
                        wire:model.live="selectedStatus"
                        class="h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-slate-800 dark:text-white"
                    >
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-3">
                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                        {{ __('hrppn.resources.attendance_log.daily.search_label') }}
                    </label>
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="{{ __('hrppn.resources.attendance_log.daily.search_placeholder') }}"
                        class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-slate-800 dark:text-white"
                    />
                </div>
            </div>
        </div>

        {{-- Compact Zero-Horizontal-Scroll Daily Attendance Table --}}
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-white/10 dark:bg-slate-900">
            @if (empty($rows))
                <div class="px-4 py-10 text-center text-xs text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.resources.attendance_log.daily.empty') }}
                </div>
            @else
                <div class="w-full overflow-x-auto md:overflow-x-visible">
                    <table class="w-full table-fixed divide-y divide-slate-200 text-left text-xs dark:divide-white/10">
                        <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wide text-slate-600 dark:bg-white/5 dark:text-slate-300">
                            <tr>
                                <th class="w-[23%] px-3 py-2.5">
                                    <button type="button" wire:click="sortDailyBy('name')" class="inline-flex items-center gap-1 hover:text-primary-600">
                                        <span>{{ __('hrppn.resources.attendance_log.fields.employee') }}</span>
                                        @if ($this->dailySortBy === 'name')
                                            <span>{{ $this->dailySortDir === 'asc' ? '↑' : '↓' }}</span>
                                        @endif
                                    </button>
                                </th>
                                <th class="w-[15%] px-2.5 py-2.5">
                                    <button type="button" wire:click="sortDailyBy('department')" class="inline-flex items-center gap-1 hover:text-primary-600">
                                        <span>{{ __('hrppn.resources.attendance_log.fields.department') }}</span>
                                        @if ($this->dailySortBy === 'department')
                                            <span>{{ $this->dailySortDir === 'asc' ? '↑' : '↓' }}</span>
                                        @endif
                                    </button>
                                </th>
                                <th class="w-[22%] px-2.5 py-2.5">
                                    <button type="button" wire:click="sortDailyBy('clock_in')" class="inline-flex items-center gap-1 hover:text-primary-600">
                                        <span>{{ __('hrppn.resources.attendance_log.fields.clock_in_and_location') }}</span>
                                        @if ($this->dailySortBy === 'clock_in')
                                            <span>{{ $this->dailySortDir === 'asc' ? '↑' : '↓' }}</span>
                                        @endif
                                    </button>
                                </th>
                                <th class="w-[22%] px-2.5 py-2.5">
                                    <button type="button" wire:click="sortDailyBy('clock_out')" class="inline-flex items-center gap-1 hover:text-primary-600">
                                        <span>{{ __('hrppn.resources.attendance_log.fields.clock_out_and_location') }}</span>
                                        @if ($this->dailySortBy === 'clock_out')
                                            <span>{{ $this->dailySortDir === 'asc' ? '↑' : '↓' }}</span>
                                        @endif
                                    </button>
                                </th>
                                <th class="w-[13%] px-2.5 py-2.5">
                                    <button type="button" wire:click="sortDailyBy('status')" class="inline-flex items-center gap-1 hover:text-primary-600">
                                        <span>{{ __('hrppn.resources.attendance_log.fields.status') }}</span>
                                        @if ($this->dailySortBy === 'status')
                                            <span>{{ $this->dailySortDir === 'asc' ? '↑' : '↓' }}</span>
                                        @endif
                                    </button>
                                </th>
                                <th class="w-[5%] px-2 py-2.5 text-right"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($rows as $row)
                                @php
                                    $hasRowNote = $row['note_category_label'] || $row['destination'] || $row['notes'];
                                    $noteAccentClass = match ($row['note_category_color'] ?? null) {
                                        'warning' => 'border-l-amber-400 dark:border-l-amber-500',
                                        'danger' => 'border-l-rose-400 dark:border-l-rose-500',
                                        'success' => 'border-l-emerald-400 dark:border-l-emerald-500',
                                        'info' => 'border-l-sky-400 dark:border-l-sky-500',
                                        'primary' => 'border-l-primary-400 dark:border-l-primary-500',
                                        default => 'border-l-slate-300 dark:border-l-slate-600',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5 {{ $hasRowNote ? 'border-b-0' : '' }}">
                                    <td class="px-3 py-2 align-top break-words">
                                        <div class="font-semibold text-slate-900 dark:text-white">{{ $row['full_name'] }}</div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $row['staff_no'] }}</div>
                                    </td>
                                    <td class="px-2.5 py-2 align-top text-slate-600 break-words dark:text-slate-300">
                                        {{ $row['department'] }}
                                    </td>
                                    <td class="px-2.5 py-2 align-top break-words">
                                        @if ($row['clock_in_time'])
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-semibold tabular-nums text-slate-900 dark:text-white">{{ $row['clock_in_time'] }}</span>
                                                @if ($row['late_minutes'] > 0)
                                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                                        +{{ $row['late_minutes'] }}m
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($row['clock_in_location'])
                                                <div
                                                    class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400"
                                                    @if ($row['clock_in_coords']) title="{{ $row['clock_in_coords'] }}" @endif
                                                >
                                                    {{ $row['clock_in_location'] }}
                                                </div>
                                            @endif
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-2.5 py-2 align-top break-words">
                                        @if ($row['clock_out_time'])
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-semibold tabular-nums text-slate-900 dark:text-white">{{ $row['clock_out_time'] }}</span>
                                                @if ($row['early_leave_minutes'] > 0)
                                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                                        -{{ $row['early_leave_minutes'] }}m
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($row['clock_out_location'])
                                                <div
                                                    class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400"
                                                    @if ($row['clock_out_coords']) title="{{ $row['clock_out_coords'] }}" @endif
                                                >
                                                    {{ $row['clock_out_location'] }}
                                                </div>
                                            @endif
                                        @elseif ($row['clock_in_time'])
                                            <span class="text-[11px] italic text-slate-400">{{ __('hrppn.resources.attendance_log.daily.not_checked_out_yet') }}</span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-2.5 py-2 align-top">
                                        <x-filament::badge :color="$row['status_color']" size="sm">
                                            {{ $row['status_label'] }}
                                        </x-filament::badge>
                                        @if ($row['status_sub'])
                                            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ $row['status_sub'] }}</div>
                                        @elseif ($row['clock_in_time'] && ! $row['is_within_geofence'])
                                            <div class="mt-0.5 text-[10px] font-medium text-rose-600 dark:text-rose-400">{{ __('hrppn.resources.attendance_log.fields.outside_geofence') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-2 py-2 text-right align-top">
                                        @if ($row['can_delete'])
                                            <button
                                                type="button"
                                                wire:click="mountAction('deleteDailyLog', { logId: {{ $row['log_id'] }} })"
                                                title="{{ __('filament-actions::delete.single.label') }}"
                                                class="inline-flex rounded p-1 text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40"
                                            >
                                                <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                                            </button>
                                        @else
                                            <span class="text-slate-300 dark:text-slate-600">-</span>
                                        @endif
                                    </td>
                                </tr>
                                @if ($hasRowNote)
                                    <tr class="bg-slate-50/40 dark:bg-white/[0.02]">
                                        <td colspan="6" class="px-3 pt-0 pb-2.5">
                                            <div class="rounded-lg border border-slate-200/80 border-l-[3px] bg-white px-3 py-2 text-[11px] leading-relaxed shadow-2xs dark:border-white/10 dark:bg-slate-900/80 {{ $noteAccentClass }}">
                                                @if ($row['note_category_label'] || $row['destination'])
                                                    <div class="flex flex-wrap items-center gap-2 {{ $row['notes'] ? 'mb-1' : '' }}">
                                                        @if ($row['note_category_label'])
                                                            <x-filament::badge :color="$row['note_category_color'] ?? 'gray'" size="sm">
                                                                {{ $row['note_category_label'] }}
                                                            </x-filament::badge>
                                                        @endif
                                                        @if ($row['destination'])
                                                            <span class="inline-flex items-center gap-1 font-medium text-slate-800 break-words dark:text-slate-100">
                                                                <x-filament::icon icon="heroicon-m-map-pin" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                                                                <span>{{ $row['destination'] }}</span>
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                                @if ($row['notes'])
                                                    <p class="whitespace-pre-line break-words text-slate-600 dark:text-slate-300">{{ trim((string) $row['notes']) }}</p>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
