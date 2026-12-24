<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-md border border-[#dfe4f1] bg-white dark:border-white/10 dark:bg-[#202530]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                <h2 class="text-sm font-bold text-[#092963] dark:text-white">
                    {{ $monthLabel }}
                </h2>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        wire:click="previousMonth"
                        class="rounded border border-[#dfe4f1] bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                    >
                        &larr; {{ __('hrppn.leave_calendar.previous_month') }}
                    </button>
                    <button
                        type="button"
                        wire:click="currentMonth"
                        class="rounded border border-[#dfe4f1] bg-white px-3 py-1.5 text-xs font-semibold text-[#0665d0] hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-sky-300"
                    >
                        {{ __('hrppn.leave_calendar.today_month') }}
                    </button>
                    <button
                        type="button"
                        wire:click="nextMonth"
                        class="rounded border border-[#dfe4f1] bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                    >
                        {{ __('hrppn.leave_calendar.next_month') }} &rarr;
                    </button>
                </div>
            </div>

            <div class="relative overflow-x-auto p-4">
                <div
                    wire:loading.delay.shortest
                    wire:target="previousMonth,nextMonth,currentMonth"
                    aria-hidden="true"
                    class="absolute inset-0 z-10 bg-white/85 p-4 backdrop-blur-[1px] dark:bg-[#202530]/85"
                >
                    <div class="flex flex-col gap-2">
                        @for ($w = 0; $w < 5; $w++)
                            <div class="grid min-w-[740px] grid-cols-7 gap-2">
                                @for ($d = 0; $d < 7; $d++)
                                    <div class="h-20 rounded border border-[#dfe4f1] p-2 dark:border-white/10">
                                        <div class="hrppn-skel-bar h-4 w-6 rounded-full"></div>
                                        <div class="hrppn-skel-bar mt-2 h-3 w-full rounded"></div>
                                    </div>
                                @endfor
                            </div>
                        @endfor
                    </div>
                </div>
                <div class="min-w-[740px]">
                    <div class="grid grid-cols-7 border-b border-[#dfe4f1] bg-[#f8f9fc] text-center text-xs font-bold text-[#092963] dark:border-white/10 dark:bg-white/5 dark:text-slate-200">
                        @foreach (['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $dayKey)
                            <div class="px-2 py-2">{{ __("hrppn.enums.day_of_week.{$dayKey}") }}</div>
                        @endforeach
                    </div>

                    @foreach ($calendarWeeks as $week)
                        <div class="grid grid-cols-7 divide-x divide-[#dfe4f1] border-b border-[#dfe4f1] dark:divide-white/10 dark:border-white/10">
                            @foreach ($week as $cell)
                                <div @class([
                                    'min-h-24 p-2 text-xs',
                                    'opacity-45' => ! $cell['inMonth'],
                                    'bg-[#f8fafd] dark:bg-white/5' => $cell['isRestDay'] && ! $cell['isToday'],
                                    'bg-[#edf4fd] dark:bg-[#0665d0]/10' => $cell['isToday'],
                                ])>
                                    <div class="mb-1 flex items-center justify-between">
                                        <span @class([
                                            'inline-flex h-6 w-6 items-center justify-center rounded-full font-bold',
                                            'bg-[#0665d0] text-white' => $cell['isToday'],
                                            'text-[#343a40] dark:text-slate-200' => ! $cell['isToday'],
                                        ])>
                                            {{ $cell['date']->day }}
                                        </span>
                                    </div>

                                    <div class="space-y-1">
                                        @foreach ($cell['holidays'] as $holiday)
                                            <div class="truncate rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" title="{{ $holiday }}">
                                                {{ $holiday }}
                                            </div>
                                        @endforeach

                                        @foreach (array_slice($cell['leaves'], 0, 3) as $leaveLabel)
                                            <div class="truncate rounded bg-[#0665d0]/15 px-1.5 py-0.5 text-[10px] font-medium text-[#0665d0] dark:bg-[#0665d0]/30 dark:text-sky-300" title="{{ $leaveLabel }}">
                                                {{ $leaveLabel }}
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="rounded-md border border-[#dfe4f1] bg-white dark:border-white/10 dark:bg-[#202530]">
            <div class="border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                <h3 class="text-sm font-bold text-[#092963] dark:text-white">
                    {{ __('hrppn.leave_calendar.on_leave_heading') }}
                </h3>
            </div>
            <div class="divide-y divide-[#dfe4f1] p-5 text-sm dark:divide-white/10">
                @forelse ($leaves as $leave)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                        <div>
                            <span class="font-bold text-[#343a40] dark:text-white">{{ $leave->employee->full_name }}</span>
                            <span class="ml-2 rounded bg-[#0665d0]/10 px-2 py-0.5 text-xs font-semibold text-[#0665d0] dark:text-sky-300">
                                {{ $leave->leaveType->localized_name }}
                            </span>
                        </div>
                        <div class="text-xs font-medium text-slate-600 dark:text-slate-300">
                            {{ $leave->start_date->format('d/m/Y') }} &ndash; {{ $leave->end_date->format('d/m/Y') }}
                            ({{ number_format($leave->days_count, 1) }} {{ __('hrppn.dashboard.days_unit') }})
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ __('hrppn.leave_calendar.no_leaves_this_month') }}
                    </p>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-panels::page>
