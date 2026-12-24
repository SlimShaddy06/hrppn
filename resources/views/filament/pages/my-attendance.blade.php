<x-filament-panels::page>
    <div
        class="space-y-6"
        x-data="{
            locating: false,
            geoError: null,
            async resolvePlaceName(lat, lng) {
                try {
                    const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&zoom=18&addressdetails=1&accept-language=ms,en`, {
                        signal: AbortSignal.timeout(2200),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        const addr = data?.address || {};
                        const raw = [data?.name, addr.building, addr.amenity, addr.office, addr.road, addr.neighbourhood, addr.suburb, addr.village, addr.town, addr.city, addr.state];
                        const parts = [];
                        const seen = new Set();
                        for (const item of raw) {
                            if (typeof item !== 'string') continue;
                            const clean = item.trim();
                            if (!clean) continue;
                            const key = clean.toLowerCase();
                            if (seen.has(key)) continue;
                            seen.add(key);
                            parts.push(clean);
                            if (parts.length >= 4) break;
                        }
                        if (parts.length > 0) return parts.join(', ');
                        if (typeof data?.display_name === 'string' && data.display_name.trim()) return data.display_name.trim().slice(0, 250);
                    }
                } catch (_) {}
                try {
                    const res = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${encodeURIComponent(lat)}&longitude=${encodeURIComponent(lng)}&localityLanguage=ms`, {
                        signal: AbortSignal.timeout(2200),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        const parts = [data?.locality, data?.city, data?.principalSubdivision].filter((v) => typeof v === 'string' && v.trim() !== '');
                        const unique = [...new Set(parts.map((v) => v.trim()))];
                        if (unique.length > 0) return unique.slice(0, 4).join(', ');
                    }
                } catch (_) {}
                return null;
            },
            captureLocation(action) {
                if (! navigator.geolocation) {
                    $wire[action]();
                    return;
                }
                this.locating = true;
                this.geoError = null;
                navigator.geolocation.getCurrentPosition(
                    async (pos) => {
                        const lat = pos.coords.latitude;
                        const lng = pos.coords.longitude;
                        $wire.set('latitude', lat);
                        $wire.set('longitude', lng);
                        const placeName = await this.resolvePlaceName(lat, lng);
                        $wire.set('locationName', placeName);
                        this.locating = false;
                        $wire[action]();
                    },
                    () => {
                        $wire.set('locationName', null);
                        this.locating = false;
                        $wire[action]();
                    },
                    { enableHighAccuracy: true, timeout: 6000 }
                );
            }
        }"
    >
        {{-- Today Quick Clock-In / Out --}}
        <x-filament::section :heading="__('hrppn.my_attendance.today_heading')">
            <div class="flex flex-wrap items-center justify-between gap-4">
                @php
                    $geocoder = app(\App\Services\Attendance\ReverseGeocoderService::class);
                    $todayInLocation = $todayLog ? $geocoder->resolveForLog($todayLog, 'in') : null;
                    $todayOutLocation = $todayLog ? $geocoder->resolveForLog($todayLog, 'out') : null;
                @endphp
                <div class="space-y-1 text-sm">
                    <div>
                        <span class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.attendance_log.fields.clock_in') }}:</span>
                        <strong class="tabular-nums">{{ $todayLog?->clock_in_at?->timezone('Asia/Kuala_Lumpur')->format('g:i:s A') ?? '-' }}</strong>
                        @if ($todayInLocation)
                            <span class="text-xs text-gray-500 dark:text-gray-400">— {{ $todayInLocation }}</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.attendance_log.fields.clock_out') }}:</span>
                        <strong class="tabular-nums">{{ $todayLog?->clock_out_at?->timezone('Asia/Kuala_Lumpur')->format('g:i:s A') ?? '-' }}</strong>
                        @if ($todayOutLocation)
                            <span class="text-xs text-gray-500 dark:text-gray-400">— {{ $todayOutLocation }}</span>
                        @endif
                    </div>
                    @if ($todayLog?->note_category || $todayLog?->destination || $todayLog?->notes)
                        @php
                            $todayAccent = match ($todayLog->note_category?->getColor()) {
                                'warning' => 'border-l-amber-400 dark:border-l-amber-500',
                                'danger' => 'border-l-rose-400 dark:border-l-rose-500',
                                'success' => 'border-l-emerald-400 dark:border-l-emerald-500',
                                'info' => 'border-l-sky-400 dark:border-l-sky-500',
                                'primary' => 'border-l-primary-400 dark:border-l-primary-500',
                                default => 'border-l-gray-300 dark:border-l-gray-600',
                            };
                        @endphp
                        <div class="mt-2 max-w-xl rounded-lg border border-gray-200/80 border-l-[3px] bg-gray-50/80 px-3 py-2 text-xs leading-relaxed dark:border-white/10 dark:bg-white/5 {{ $todayAccent }}">
                            @if ($todayLog->note_category || filled($todayLog->destination))
                                <div class="flex flex-wrap items-center gap-2 {{ filled($todayLog->notes) ? 'mb-1' : '' }}">
                                    @if ($todayLog->note_category)
                                        <x-filament::badge :color="$todayLog->note_category->getColor()" size="sm">
                                            {{ $todayLog->note_category->getLabel() }}
                                        </x-filament::badge>
                                    @endif
                                    @if (filled($todayLog->destination))
                                        <span class="inline-flex items-center gap-1 font-medium text-gray-800 break-words dark:text-gray-100">
                                            <x-filament::icon icon="heroicon-m-map-pin" class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                                            <span>{{ $todayLog->destination }}</span>
                                        </span>
                                    @endif
                                </div>
                            @endif
                            @if (filled($todayLog->notes))
                                <p class="whitespace-pre-line break-words text-gray-600 dark:text-gray-300">{{ trim((string) $todayLog->notes) }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap gap-2">
                    <x-filament::button
                        color="success"
                        icon="heroicon-o-arrow-right-end-on-rectangle"
                        x-on:click="captureLocation('clockIn')"
                        x-bind:disabled="locating"
                    >
                        {{ __('hrppn.my_attendance.clock_in_btn') }}
                    </x-filament::button>
                    <x-filament::button
                        color="warning"
                        icon="heroicon-o-arrow-left-start-on-rectangle"
                        x-on:click="captureLocation('clockOut')"
                        x-bind:disabled="locating"
                    >
                        {{ __('hrppn.my_attendance.clock_out_btn') }}
                    </x-filament::button>
                    <x-filament::button
                        color="gray"
                        icon="heroicon-o-pencil-square"
                        wire:click="mountAction('editNote', { workDate: '{{ $today }}' })"
                    >
                        {{ __('hrppn.my_attendance.edit_note_btn') }}
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Full Monthly Day-by-Day Attendance Table --}}
        <x-filament::section :heading="__('hrppn.my_attendance.history_heading').' — '.$monthLabel">
            <x-slot name="afterHeader">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            wire:click="previousMonth"
                            title="{{ __('hrppn.my_attendance.prev_month') }}"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/10"
                        >
                            &lsaquo;
                        </button>
                        <select
                            wire:model.live="selectedMonth"
                            aria-label="{{ __('hrppn.my_attendance.month_label') }}"
                            class="h-8 rounded-lg border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-gray-900 dark:text-white"
                        >
                            @foreach ($months as $monthNum => $monthName)
                                <option value="{{ $monthNum }}">{{ $monthName }}</option>
                            @endforeach
                        </select>
                        <select
                            wire:model.live="selectedYear"
                            aria-label="{{ __('hrppn.resources.payroll_run.fields.year') }}"
                            class="h-8 rounded-lg border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-900 focus:border-primary-500 focus:outline-none dark:border-white/15 dark:bg-gray-900 dark:text-white"
                        >
                            @foreach ($years as $yearOption)
                                <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                            @endforeach
                        </select>
                        <button
                            type="button"
                            wire:click="nextMonth"
                            title="{{ __('hrppn.my_attendance.next_month') }}"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/10"
                        >
                            &rsaquo;
                        </button>
                        @if (! $isCurrentMonth)
                            <button
                                type="button"
                                wire:click="goCurrentMonth"
                                class="inline-flex h-8 items-center rounded-lg border border-primary-300 bg-primary-50 px-2.5 text-xs font-semibold text-primary-700 hover:bg-primary-100 dark:border-sky-500/30 dark:bg-sky-950/40 dark:text-sky-300"
                            >
                                {{ __('hrppn.my_attendance.current_month_btn') }}
                            </button>
                        @endif
                    </div>

                    <x-filament::button
                        color="primary"
                        size="sm"
                        icon="heroicon-o-plus"
                        wire:click="mountAction('editNote')"
                    >
                        {{ __('hrppn.my_attendance.add_date_note_btn') }}
                    </x-filament::button>
                </div>
            </x-slot>

            {{-- Monthly KPI Summary Strip --}}
            <div class="mb-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_present') }}</div>
                    <div class="text-lg font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $summary['present'] }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_late') }}</div>
                    <div class="text-lg font-bold tabular-nums text-amber-600 dark:text-amber-400">{{ $summary['late'] }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_incomplete') }}</div>
                    <div class="text-lg font-bold tabular-nums text-orange-600 dark:text-orange-400">{{ $summary['incomplete'] }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_missing') }}</div>
                    <div class="text-lg font-bold tabular-nums text-rose-600 dark:text-rose-400">{{ $summary['missing'] }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_notes') }}</div>
                    <div class="text-lg font-bold tabular-nums text-sky-600 dark:text-sky-400">{{ $summary['notes'] }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.summary_hours') }}</div>
                    <div class="text-lg font-bold tabular-nums text-gray-900 dark:text-white">{{ number_format($summary['total_hours'], 2) }}</div>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 text-[11px] font-semibold uppercase tracking-wide text-gray-600 dark:bg-white/5 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-2.5 whitespace-nowrap">{{ __('hrppn.resources.attendance_log.fields.work_date') }}</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">{{ __('hrppn.my_attendance.cols.day') }}</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">{{ __('hrppn.my_attendance.cols.time_in') }}</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">{{ __('hrppn.my_attendance.cols.time_out') }}</th>
                            <th class="px-2.5 py-2.5 text-center whitespace-nowrap">{{ __('hrppn.my_attendance.cols.hours') }}</th>
                            <th class="px-2.5 py-2.5 min-w-[200px]">{{ __('hrppn.my_attendance.cols.notes') }}</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">{{ __('hrppn.my_attendance.cols.status') }}</th>
                            <th class="px-3 py-2.5 text-right whitespace-nowrap">{{ __('hrppn.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($monthlyRows as $row)
                            @php
                                $rowClass = match ($row['row_type']) {
                                    'weekend' => 'bg-slate-50/90 text-slate-500 dark:bg-slate-800/40 dark:text-slate-400',
                                    'holiday' => 'bg-lime-50/80 text-lime-900 dark:bg-lime-950/25 dark:text-lime-200',
                                    'leave' => 'bg-sky-50/70 dark:bg-sky-950/25',
                                    'missing' => 'bg-rose-50/60 dark:bg-rose-950/25',
                                    'noted' => 'bg-amber-50/40 dark:bg-amber-950/15',
                                    default => 'bg-white hover:bg-gray-50/70 dark:bg-transparent dark:hover:bg-white/5',
                                };
                                if ($row['is_today']) {
                                    $rowClass .= ' ring-1 ring-inset ring-primary-400/60';
                                }
                            @endphp
                            <tr class="{{ $rowClass }}">
                                <td class="px-3 py-2 font-semibold tabular-nums whitespace-nowrap">
                                    {{ $row['date_display'] }}
                                    @if ($row['is_today'])
                                        <span class="ml-1 rounded bg-primary-100 px-1 py-0.5 text-[10px] font-bold text-primary-700 dark:bg-primary-900/50 dark:text-primary-300">
                                            {{ __('hrppn.resources.attendance_log.daily.today') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-2.5 py-2 whitespace-nowrap">{{ $row['day_name'] }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap">
                                    @if ($row['clock_in_display'])
                                        <span class="font-medium tabular-nums text-gray-900 dark:text-white" @if ($row['clock_in_location']) title="{{ $row['clock_in_location'] }}" @endif>
                                            {{ $row['clock_in_display'] }}
                                        </span>
                                        @if ($row['clock_in_location'])
                                            <div class="max-w-[160px] truncate text-[10px] text-gray-400" title="{{ $row['clock_in_location'] }}">
                                                {{ $row['clock_in_location'] }}
                                            </div>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-2.5 py-2 whitespace-nowrap">
                                    @if ($row['clock_out_display'])
                                        <span class="font-medium tabular-nums text-gray-900 dark:text-white" @if ($row['clock_out_location']) title="{{ $row['clock_out_location'] }}" @endif>
                                            {{ $row['clock_out_display'] }}
                                        </span>
                                        @if ($row['clock_out_location'])
                                            <div class="max-w-[160px] truncate text-[10px] text-gray-400" title="{{ $row['clock_out_location'] }}">
                                                {{ $row['clock_out_location'] }}
                                            </div>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-2.5 py-2 text-center font-medium tabular-nums whitespace-nowrap">
                                    {{ $row['hours_display'] ?? '' }}
                                </td>
                                <td class="max-w-[280px] px-2.5 py-2 align-top">
                                    <div class="space-y-1.5">
                                        @if ($row['holiday_name'])
                                            <div class="inline-flex items-center gap-1.5 rounded-md bg-lime-100/80 px-2 py-0.5 text-[11px] font-semibold text-lime-800 dark:bg-lime-900/40 dark:text-lime-200">
                                                <x-filament::icon icon="heroicon-m-calendar-days" class="h-3.5 w-3.5 shrink-0" />
                                                <span class="break-words">{{ $row['holiday_name'] }}</span>
                                            </div>
                                        @endif
                                        @if ($row['leave_name'] && ! $row['clock_in_display'])
                                            <div class="inline-flex items-center gap-1.5 rounded-md bg-sky-100/80 px-2 py-0.5 text-[11px] font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200">
                                                <x-filament::icon icon="heroicon-m-briefcase" class="h-3.5 w-3.5 shrink-0" />
                                                <span class="break-words">{{ $row['leave_name'] }}</span>
                                            </div>
                                        @endif
                                        @if ($row['has_note'])
                                            @php
                                                $rowNoteColor = $row['note_category_label'] ? $row['note_category_color'] : $row['status_color'];
                                                $rowAccent = match ($rowNoteColor) {
                                                    'warning' => 'border-l-amber-400 dark:border-l-amber-500',
                                                    'danger' => 'border-l-rose-400 dark:border-l-rose-500',
                                                    'success' => 'border-l-emerald-400 dark:border-l-emerald-500',
                                                    'info' => 'border-l-sky-400 dark:border-l-sky-500',
                                                    'primary' => 'border-l-primary-400 dark:border-l-primary-500',
                                                    default => 'border-l-gray-300 dark:border-l-gray-600',
                                                };
                                            @endphp
                                            <div class="rounded-md border border-gray-200/80 border-l-[3px] bg-white/90 px-2.5 py-1.5 text-[11px] leading-relaxed shadow-2xs dark:border-white/10 dark:bg-gray-900/60 {{ $rowAccent }}">
                                                @if ($row['note_category_label'] || filled($row['destination']))
                                                    <div class="flex flex-wrap items-center gap-1.5 {{ filled($row['notes']) ? 'mb-1' : '' }}">
                                                        @if ($row['note_category_label'])
                                                            <x-filament::badge :color="$row['note_category_color']" size="sm">
                                                                {{ $row['note_category_label'] }}
                                                            </x-filament::badge>
                                                        @endif
                                                        @if (filled($row['destination']))
                                                            <span class="inline-flex items-center gap-1 font-medium text-gray-800 break-words dark:text-gray-100">
                                                                <x-filament::icon icon="heroicon-m-map-pin" class="h-3 w-3 shrink-0 text-gray-400" />
                                                                <span>{{ $row['destination'] }}</span>
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                                @if (filled($row['notes']))
                                                    <p class="whitespace-pre-line break-words text-gray-600 dark:text-gray-300">{{ trim((string) $row['notes']) }}</p>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-2.5 py-2 whitespace-nowrap">
                                    @if ($row['status_label'] === '-')
                                        <span class="text-gray-300 dark:text-gray-600">-</span>
                                    @else
                                        <div class="flex items-center gap-1">
                                            <x-filament::badge :color="$row['status_color']" size="sm">
                                                {{ $row['status_label'] }}
                                            </x-filament::badge>
                                            @if ($row['status_sub'])
                                                <span class="text-[10px] font-semibold text-gray-500 dark:text-gray-400">
                                                    {{ $row['status_sub'] }}
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        wire:click="mountAction('editNote', {{ $row['log_id'] ? "{ logId: {$row['log_id']} }" : "{ workDate: '{$row['date_str']}' }" }})"
                                        class="inline-flex items-center gap-1 rounded-md border px-2 py-1 text-[11px] font-medium transition
                                            {{ $row['has_note']
                                                ? 'border-primary-200 bg-primary-50 text-primary-700 hover:bg-primary-100 dark:border-primary-500/30 dark:bg-primary-950/40 dark:text-primary-300'
                                                : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-white/10' }}"
                                    >
                                        <x-filament::icon icon="heroicon-o-pencil-square" class="h-3.5 w-3.5" />
                                        <span>{{ __('hrppn.my_attendance.edit_note_btn') }}</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
