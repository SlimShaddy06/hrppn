<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Top Greeting & Live Date/Time Header --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-[#343a40] sm:text-[1.65rem] dark:text-white">
                    {{ $greeting }}
                </h1>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                    <span>{{ __('hrppn.dashboard.subtitle', ['branch' => $tenant ? "{$tenant->code} — {$tenant->name}" : '-']) }}</span>
                    @if ($roleLabel !== '')
                        <span class="inline-flex items-center rounded-full bg-[#0665d0]/10 px-2.5 py-0.5 text-xs font-semibold text-[#0665d0] dark:bg-[#0665d0]/20 dark:text-sky-300">
                            {{ $roleLabel }}
                        </span>
                    @endif
                </div>
            </div>

            <div
                x-data="{
                    timeText: '{{ $now->format('h:i:s A') }}',
                    init() {
                        setInterval(() => {
                            const d = new Date();
                            this.timeText = d.toLocaleTimeString('en-MY', {
                                timeZone: 'Asia/Kuala_Lumpur',
                                hour: '2-digit',
                                minute: '2-digit',
                                second: '2-digit',
                                hour12: true
                            });
                        }, 1000);
                    }
                }"
                class="inline-flex items-center gap-4 self-start rounded-md border border-[#dfe4f1] bg-white px-4 py-2 text-xs font-medium text-[#343a40] sm:self-auto dark:border-white/10 dark:bg-[#202530] dark:text-slate-300"
            >
                <span class="inline-flex items-center gap-1.5">
                    <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4 text-[#0665d0]" />
                    <span>{{ $now->locale(app()->getLocale())->translatedFormat('d M Y | l') }}</span>
                </span>
                <span class="h-3.5 w-px bg-[#dfe4f1] dark:bg-white/10"></span>
                <span class="inline-flex items-center gap-1.5 tabular-nums">
                    <x-filament::icon icon="heroicon-o-clock" class="h-4 w-4 text-[#d45f3b]" />
                    <span x-text="timeText"></span>
                </span>
            </div>
        </div>

        @if ($isAdminView)
            {{-- Approval Quick Menu Bar --}}
            @if (! empty($approvalTiles))
                <div class="rounded-xl border border-[#dfe4f1] bg-white p-5 shadow-xs dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center gap-2.5">
                        <h2 class="text-base font-bold tracking-tight text-[#1e293b] dark:text-white">
                            {{ __('hrppn.dashboard.approval_heading') }}
                        </h2>
                        <span class="inline-flex min-w-7 items-center justify-center rounded-full border border-rose-300 bg-rose-50 px-2.5 py-0.5 text-xs font-bold text-rose-500 tabular-nums dark:border-rose-500/40 dark:bg-rose-500/15 dark:text-rose-300">
                            {{ $approvalTotal }}
                        </span>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-3.5 sm:grid-cols-3 lg:grid-cols-6">
                        @foreach ($approvalTiles as $tile)
                            <a
                                href="{{ $tile['url'] }}"
                                wire:navigate
                                class="group relative flex flex-col items-center justify-center rounded-xl border border-[#e5e9f2] bg-white px-3 py-5 text-center transition-all duration-150 hover:-translate-y-0.5 hover:border-[#0665d0]/45 hover:shadow-md dark:border-white/10 dark:bg-[#242933] dark:hover:border-sky-400/50"
                            >
                                <span class="absolute top-2.5 right-3 text-xs font-bold text-rose-500 tabular-nums dark:text-rose-400">
                                    {{ $tile['count'] }}
                                </span>

                                <div class="flex h-11 w-11 items-center justify-center">
                                    @switch($tile['key'])
                                        @case('leave')
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <rect x="6" y="7" width="24" height="23" rx="6" stroke="#0d3b66" stroke-width="2" />
                                                <path d="M12 4.5V9M24 4.5V9" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" />
                                                <path d="M11.5 18.5H16.5M14 16V21" stroke="#0d3b66" stroke-width="2" stroke-linecap="round" />
                                                <path d="M14 7H24C27.3137 7 30 9.68629 30 13V15" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" />
                                            </svg>
                                            @break

                                        @case('financial')
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <rect x="6" y="13" width="24" height="16" rx="5" stroke="#0d3b66" stroke-width="2" />
                                                <path d="M9 13L13.5 7.5H23.5L27 13" stroke="#14b8a6" stroke-width="2" stroke-linejoin="round" />
                                                <path d="M18 18V24M15 21H21" stroke="#0d3b66" stroke-width="2" stroke-linecap="round" />
                                            </svg>
                                            @break

                                        @case('overtime')
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <rect x="6" y="7" width="21" height="21" rx="5" stroke="#0d3b66" stroke-width="2" />
                                                <path d="M11.5 4.5V8.5M21.5 4.5V8.5M6 13H27" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" />
                                                <path d="M23.5 29.5L30.5 22.5L28 20L21 27V29.5H23.5Z" stroke="#0d3b66" stroke-width="1.8" stroke-linejoin="round" fill="white" />
                                            </svg>
                                            @break

                                        @case('payroll')
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <path d="M27.5 18C27.5 23.2467 23.2467 27.5 18 27.5C12.7533 27.5 8.5 23.2467 8.5 18C8.5 12.7533 12.7533 8.5 18 8.5" stroke="#0d3b66" stroke-width="2" stroke-linecap="round" />
                                                <path d="M22.5 8.5H28.5V14.5M28.5 8.5L22.5 14.5" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path d="M18 13.5V22.5M20.5 15.5C20.5 14.4 19.4 13.8 18 13.8C16.6 13.8 15.5 14.4 15.5 15.5C15.5 16.6 16.6 17.2 18 17.5C19.4 17.8 20.5 18.4 20.5 19.6C20.5 20.8 19.4 21.5 18 21.5C16.6 21.5 15.5 20.8 15.5 19.7" stroke="#0d3b66" stroke-width="1.9" stroke-linecap="round" />
                                            </svg>
                                            @break

                                        @case('profile_update')
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <path d="M9 6.5H24.5C26.1569 6.5 27.5 7.84315 27.5 9.5V29.5L24.5 27.5L21.5 29.5L18.5 27.5L15.5 29.5L12.5 27.5L9.5 29.5V9.5C9.5 7.84315 10.8431 6.5 12.5 6.5" stroke="#0d3b66" stroke-width="2" stroke-linejoin="round" />
                                                <path d="M15 14.5H21M18 11.5V17.5" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" />
                                                <path d="M14.5 21.5H22.5" stroke="#0d3b66" stroke-width="2" stroke-linecap="round" />
                                            </svg>
                                            @break

                                        @default
                                            <svg viewBox="0 0 36 36" fill="none" class="h-9 w-9">
                                                <circle cx="18" cy="19.5" r="10.5" stroke="#0d3b66" stroke-width="2" />
                                                <path d="M15 5.5H21M18 5.5V9M18 14.5V19.5L21.5 21.5" stroke="#14b8a6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                    @endswitch
                                </div>

                                <span class="mt-2.5 text-xs font-semibold leading-snug text-[#1e293b] group-hover:text-[#0665d0] dark:text-slate-100 dark:group-hover:text-sky-300">
                                    {{ $tile['label'] }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Top 3-Card Row --}}
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                {{-- Card 1: Total Staff + Vertical Bar Chart --}}
                <div class="flex flex-col rounded-md border border-[#dfe4f1] bg-white lg:col-span-4 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center justify-between border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                        <h2 class="text-sm font-semibold text-[#343a40] dark:text-white">
                            {{ __('hrppn.dashboard.total_staff') }}
                        </h2>
                        <a href="{{ $employmentsUrl }}" wire:navigate class="text-xs font-semibold text-[#0665d0] hover:underline dark:text-sky-400">
                            {{ __('hrppn.dashboard.view_details') }}
                        </a>
                    </div>

                    <div class="flex flex-1 flex-col justify-between p-5">
                        <div class="flex items-start gap-4">
                            <div class="text-4xl leading-none font-extrabold tracking-tight text-[#343a40] tabular-nums dark:text-white">
                                {{ $totalStaff }}
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($barData as $item)
                                    <span class="inline-flex items-center gap-1 rounded border border-[#dfe4f1] bg-[#f8f9fc] px-2 py-0.5 text-[11px] font-medium text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
                                        <span>{{ $item['label'] }}</span>
                                        <strong class="font-bold text-[#343a40] dark:text-white">{{ $item['count'] }}</strong>
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        {{-- Vertical Bar Chart --}}
                        <div class="mt-6">
                            <div class="relative flex h-44 items-end justify-between gap-2 border-b border-[#dfe4f1] px-2 pt-4 dark:border-white/10">
                                <div class="pointer-events-none absolute inset-x-0 top-4 bottom-0 flex flex-col justify-between">
                                    <div class="border-t border-dashed border-slate-200 dark:border-white/10"></div>
                                    <div class="border-t border-dashed border-slate-200 dark:border-white/10"></div>
                                    <div class="border-t border-dashed border-slate-200 dark:border-white/10"></div>
                                    <div></div>
                                </div>

                                @foreach ($barData as $index => $item)
                                    @php
                                        $heightPct = $item['count'] > 0 ? max(8, (int) round(($item['count'] / $maxBarValue) * 100)) : 4;
                                        $barColor = match ($index % 3) {
                                            0 => 'bg-[#0665d0]',
                                            1 => 'bg-[#14b8a6]',
                                            default => 'bg-[#092963]',
                                        };
                                    @endphp
                                    <div class="group relative z-10 flex h-full flex-1 flex-col items-center justify-end" title="{{ $item['label'] }}: {{ $item['count'] }}">
                                        <span class="mb-1 text-[11px] font-bold text-slate-600 tabular-nums dark:text-slate-300">
                                            {{ $item['count'] }}
                                        </span>
                                        <div
                                            class="w-3.5 rounded-t-full transition-all duration-200 group-hover:opacity-85 sm:w-4 {{ $barColor }}"
                                            style="height: {{ $heightPct }}%;"
                                        ></div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="mt-2 flex items-center justify-between gap-2 px-2">
                                @foreach ($barData as $item)
                                    <div class="flex-1 truncate text-center text-[10px] font-semibold tracking-tight text-slate-500 dark:text-slate-400" title="{{ $item['label'] }}">
                                        {{ $item['short'] }}
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Card 2: Positions & Staff Status (Dual Donuts) --}}
                <div class="flex flex-col rounded-md border border-[#dfe4f1] bg-white lg:col-span-4 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center justify-between border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                        <h2 class="text-sm font-semibold text-[#343a40] dark:text-white">
                            {{ __('hrppn.dashboard.headcount_and_status') }}
                        </h2>
                        <a href="{{ $positionsUrl }}" wire:navigate class="text-xs font-semibold text-[#0665d0] hover:underline dark:text-sky-400">
                            {{ __('hrppn.dashboard.view_details') }}
                        </a>
                    </div>

                    <div class="grid flex-1 grid-cols-2 gap-3 p-4">
                        @php
                            $circumference = 251.2;
                            $headcountOffset = $circumference - ($circumference * ($headcountPct / 100));
                            $activeRateOffset = $circumference - ($circumference * ($activeRatePct / 100));
                        @endphp

                        {{-- Left Donut: Positions Filled --}}
                        <div class="flex flex-col justify-between rounded-md border border-[#dfe4f1] bg-[#f8f9fc] p-3.5 dark:border-white/10 dark:bg-white/5">
                            <div>
                                <div class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    {{ __('hrppn.dashboard.positions_filled') }}
                                </div>
                                <div class="mt-0.5 text-right text-lg font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                    {{ $filledHeadcount }}/{{ $approvedHeadcount }}
                                </div>
                            </div>

                            <div class="my-3 flex items-center justify-center">
                                <div class="relative h-24 w-24">
                                    <svg viewBox="0 0 100 100" class="h-full w-full -rotate-90">
                                        <circle cx="50" cy="50" r="40" fill="none" stroke="currentColor" stroke-width="10" class="text-slate-200 dark:text-slate-700" />
                                        <circle
                                            cx="50"
                                            cy="50"
                                            r="40"
                                            fill="none"
                                            stroke="#0665d0"
                                            stroke-width="10"
                                            stroke-linecap="round"
                                            stroke-dasharray="{{ $circumference }}"
                                            stroke-dashoffset="{{ $headcountOffset }}"
                                        />
                                    </svg>
                                    <div class="absolute inset-0 flex items-center justify-center text-sm font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                        {{ $headcountPct }}%
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1 border-t border-[#dfe4f1] pt-2 text-[11px] dark:border-white/10">
                                @foreach ($employmentTypeBreakdown as $typeRow)
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="truncate text-slate-500 dark:text-slate-400">{{ $typeRow['label'] }}</span>
                                        <span class="font-bold text-[#343a40] tabular-nums dark:text-white">{{ $typeRow['count'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Right Donut: Active Staff Rate --}}
                        <div class="flex flex-col justify-between rounded-md border border-[#dfe4f1] bg-[#f8f9fc] p-3.5 dark:border-white/10 dark:bg-white/5">
                            <div>
                                <div class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    {{ __('hrppn.dashboard.active_staff_rate') }}
                                </div>
                                <div class="mt-0.5 text-right text-lg font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                    {{ $totalStaff }}/{{ $totalEmployments }}
                                </div>
                            </div>

                            <div class="my-3 flex items-center justify-center">
                                <div class="relative h-24 w-24">
                                    <svg viewBox="0 0 100 100" class="h-full w-full -rotate-90">
                                        <circle cx="50" cy="50" r="40" fill="none" stroke="currentColor" stroke-width="10" class="text-slate-200 dark:text-slate-700" />
                                        <circle
                                            cx="50"
                                            cy="50"
                                            r="40"
                                            fill="none"
                                            stroke="#14b8a6"
                                            stroke-width="10"
                                            stroke-linecap="round"
                                            stroke-dasharray="{{ $circumference }}"
                                            stroke-dashoffset="{{ $activeRateOffset }}"
                                        />
                                    </svg>
                                    <div class="absolute inset-0 flex items-center justify-center text-sm font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                        {{ $activeRatePct }}%
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1 border-t border-[#dfe4f1] pt-2 text-[11px] dark:border-white/10">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500 dark:text-slate-400">{{ __('hrppn.dashboard.status_active') }}</span>
                                    <span class="font-bold text-[#343a40] tabular-nums dark:text-white">{{ $totalStaff }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[#0665d0] dark:text-sky-400">{{ __('hrppn.dashboard.status_unpaid_leave') }}</span>
                                    <span class="font-bold text-[#343a40] tabular-nums dark:text-white">{{ $unpaidLeaveCount }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[#d45f3b]">{{ __('hrppn.dashboard.status_other') }}</span>
                                    <span class="font-bold text-[#343a40] tabular-nums dark:text-white">{{ $otherStatusCount }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Card 3: Recent Events & Audit (Dated List) --}}
                <div class="flex flex-col rounded-md border border-[#dfe4f1] bg-white lg:col-span-4 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center justify-between border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                        <h2 class="text-sm font-semibold text-[#343a40] dark:text-white">
                            {{ __('hrppn.dashboard.recent_events') }}
                        </h2>
                        <a href="{{ $activitiesUrl }}" wire:navigate class="text-xs font-semibold text-[#0665d0] hover:underline dark:text-sky-400">
                            {{ __('hrppn.dashboard.view_all') }}
                        </a>
                    </div>

                    <div class="flex-1 divide-y divide-[#dfe4f1] p-5 dark:divide-white/10">
                        @forelse ($recentItems as $item)
                            <div class="flex items-center gap-3.5 py-2.5 first:pt-0 last:pb-0">
                                <div class="w-14 shrink-0 text-center leading-tight">
                                    <div class="text-xs font-extrabold text-[#0665d0] dark:text-sky-400">
                                        {{ $item['month'] }} {{ $item['day'] }}
                                    </div>
                                    <div class="text-[11px] font-medium text-slate-400">
                                        {{ $item['year'] }}
                                    </div>
                                </div>
                                <div class="h-8 w-0.5 shrink-0 rounded-full bg-[#0665d0]"></div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-xs font-semibold text-[#343a40] dark:text-white" title="{{ $item['title'] }}">
                                        {{ $item['title'] }}
                                    </div>
                                    <div class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $item['subtitle'] }}
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                {{ __('hrppn.dashboard.no_recent_events') }}
                            </p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Bottom 2-Card Row --}}
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                {{-- Bottom-Left: Weekly Calendar & Milestones --}}
                <div class="flex flex-col rounded-md border border-[#dfe4f1] bg-white lg:col-span-8 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-semibold text-[#343a40] dark:text-white">
                                {{ __('hrppn.dashboard.weekly_calendar') }}
                            </h2>
                            @if ($this->createCalendarEventAction->isVisible())
                                {{ $this->createCalendarEventAction }}
                            @endif
                            @if (! empty($calendarEventsUrl))
                                <a
                                    href="{{ $calendarEventsUrl }}"
                                    wire:navigate
                                    class="inline-flex items-center gap-1 rounded border border-[#dfe4f1] bg-white px-2 py-0.5 text-[11px] font-medium text-[#343a40] transition hover:border-[#0665d0] hover:text-[#0665d0] dark:border-white/15 dark:bg-white/5 dark:text-slate-200 dark:hover:text-sky-300"
                                >
                                    <span>{{ __('hrppn.dashboard.manage_calendar_events') }}</span>
                                </a>
                            @endif
                        </div>
                        <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#343a40] dark:text-slate-200">
                            <button type="button" wire:click="previousWeek" class="rounded p-1 hover:bg-[#e8ecf5] dark:hover:bg-white/10" aria-label="Previous week">
                                <x-filament::icon icon="heroicon-o-chevron-left" class="h-4 w-4" />
                            </button>
                            <button type="button" wire:click="currentWeek" class="rounded px-2 py-0.5 hover:bg-[#e8ecf5] dark:hover:bg-white/10">
                                {{ $weekStart->locale(app()->getLocale())->translatedFormat('d M') }} – {{ $weekEnd->locale(app()->getLocale())->translatedFormat('d M, Y') }}
                            </button>
                            <button type="button" wire:click="nextWeek" class="rounded p-1 hover:bg-[#e8ecf5] dark:hover:bg-white/10" aria-label="Next week">
                                <x-filament::icon icon="heroicon-o-chevron-right" class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <div class="relative overflow-x-auto p-4">
                        <div
                            wire:loading.delay.shortest
                            wire:target="previousWeek,nextWeek,currentWeek"
                            aria-hidden="true"
                            class="absolute inset-0 z-10 bg-white/80 p-4 backdrop-blur-[1px] dark:bg-[#202530]/80"
                        >
                            <div class="flex h-full items-center justify-center">
                                <div class="grid w-full min-w-[680px] grid-cols-7 gap-2">
                                    @for ($s = 0; $s < 7; $s++)
                                        <div class="space-y-2 rounded-md border border-[#dfe4f1] p-2.5 dark:border-white/10">
                                            <div class="hrppn-skel-bar h-5 w-full rounded"></div>
                                            <div class="hrppn-skel-bar h-4 w-4/5 rounded"></div>
                                            <div class="hrppn-skel-bar h-4 w-3/5 rounded"></div>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                        </div>
                        <div class="grid min-w-[680px] grid-cols-7 divide-x divide-[#dfe4f1] rounded-md border border-[#dfe4f1] dark:divide-white/10 dark:border-white/10">
                            @foreach ($calendarDays as $day)
                                <div @class([
                                    'flex min-h-32 flex-col',
                                    'bg-[#f2f4f9] dark:bg-white/5' => $day['isRestDay'] && ! $day['isToday'],
                                    'bg-[#e8ecf5] dark:bg-[#0665d0]/10' => $day['isToday'],
                                ])>
                                    <div @class([
                                        'border-b border-[#dfe4f1] px-2.5 py-2 text-center text-xs font-semibold dark:border-white/10',
                                        'bg-[#0665d0] text-white' => $day['isToday'],
                                        'bg-[#f8f9fc] text-[#343a40] dark:bg-[#242933] dark:text-slate-200' => ! $day['isToday'],
                                    ])>
                                        {{ $day['dateLabel'] }}
                                    </div>

                                    <div class="flex flex-1 flex-col gap-1.5 p-2">
                                        @if ($day['isRestDay'])
                                            <span class="rounded bg-[#dfe4f1] px-1.5 py-0.5 text-[10px] font-semibold text-[#343a40] dark:bg-white/10 dark:text-slate-300">
                                                {{ __('hrppn.dashboard.rest_day') }}
                                            </span>
                                        @endif

                                        @foreach ($day['events'] as $evt)
                                            @php
                                                $chipColor = match ($evt['color']) {
                                                    'accent' => 'bg-[#d45f3b] text-white',
                                                    'teal' => 'bg-[#14b8a6] text-white',
                                                    'cobalt' => 'bg-[#0665d0] text-white',
                                                    default => 'bg-[#2a303c] text-white',
                                                };
                                            @endphp
                                            <div class="truncate rounded px-1.5 py-1 text-[10px] font-semibold {{ $chipColor }}" title="{{ $evt['label'] }}">
                                                {{ $evt['label'] }}
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Bottom-Right: Pending & Reminders --}}
                <div class="flex flex-col rounded-md border border-[#dfe4f1] bg-white lg:col-span-4 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center justify-between border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                        <h2 class="text-sm font-semibold text-[#343a40] dark:text-white">
                            {{ __('hrppn.dashboard.pending_and_alerts') }}
                        </h2>
                        <span class="rounded border border-[#dfe4f1] bg-white px-2 py-0.5 text-[11px] font-semibold text-[#343a40] dark:border-white/10 dark:bg-[#2a303c] dark:text-slate-300">
                            {{ $isHqView ? __('hrppn.dashboard.all_branches_scope') : ($tenant?->code ?? '-') }}
                        </span>
                    </div>

                    <div class="flex-1 divide-y divide-[#dfe4f1] p-5 dark:divide-white/10">
                        @forelse ($alerts as $alert)
                            <a href="{{ $alert['url'] }}" wire:navigate class="flex items-start gap-3 py-2.5 transition-colors first:pt-0 last:pb-0 hover:opacity-85">
                                <div @class([
                                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white',
                                    'bg-[#d45f3b]' => $alert['badge'] === 'danger',
                                    'bg-[#0665d0]' => $alert['badge'] !== 'danger',
                                ])>
                                    {{ mb_strtoupper(mb_substr($alert['name'], 0, 1)) }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-xs font-bold text-[#343a40] dark:text-white">
                                        {{ $alert['name'] }}
                                    </div>
                                    <div class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $alert['detail'] }}
                                    </div>
                                    <div class="mt-0.5 text-[10px] font-medium text-slate-400">
                                        {{ $alert['date'] }}
                                    </div>
                                </div>
                            </a>
                        @empty
                            <div class="flex h-full flex-col items-center justify-center py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                <x-filament::icon icon="heroicon-o-check-circle" class="mb-2 h-8 w-8 text-[#14b8a6]" />
                                <p>{{ __('hrppn.dashboard.no_pending_alerts') }}</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        @else
            {{-- Standard User (ESS) View --}}
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <div class="rounded-lg border border-[#dfe4f1] bg-white shadow-xs lg:col-span-4 dark:border-white/10 dark:bg-slate-900">
                    <div class="border-b border-[#dfe4f1] bg-[#f6f8fc] px-5 py-3.5 dark:border-white/10 dark:bg-white/5">
                        <h2 class="text-sm font-bold text-[#092963] dark:text-white">
                            {{ __('hrppn.dashboard.my_profile_summary') }}
                        </h2>
                    </div>
                    <div class="p-5 text-sm">
                        @if ($linkedEmployment !== null)
                            <dl class="space-y-3">
                                <div class="flex justify-between gap-2">
                                    <dt class="text-slate-500 dark:text-slate-400">{{ __('hrppn.dashboard.staff_no') }}</dt>
                                    <dd class="font-bold text-[#092963] dark:text-white">{{ $linkedEmployment->staff_no }}</dd>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-slate-500 dark:text-slate-400">{{ __('hrppn.dashboard.department') }}</dt>
                                    <dd class="font-medium text-slate-700 dark:text-slate-200">{{ $linkedEmployment->department?->localized_name ?? '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <dt class="text-slate-500 dark:text-slate-400">{{ __('hrppn.dashboard.position') }}</dt>
                                    <dd class="font-medium text-slate-700 dark:text-slate-200">{{ $linkedEmployment->position?->localized_name ?? '-' }}</dd>
                                </div>
                            </dl>
                            <div class="mt-4 space-y-2">
                                <a
                                    href="{{ $myProfileUrl }}"
                                    wire:navigate
                                    class="inline-flex w-full items-center justify-center gap-1.5 rounded-md border border-[#dfe4f1] bg-[#f8f9fc] px-3 py-1.5 text-xs font-semibold text-[#092963] transition hover:bg-slate-100 dark:border-white/15 dark:bg-white/5 dark:text-white dark:hover:bg-white/10"
                                >
                                    <x-filament::icon icon="heroicon-o-identification" class="h-3.5 w-3.5" />
                                    <span>{{ __('hrppn.dashboard.update_profile') }}</span>
                                </a>
                                <div class="grid grid-cols-2 gap-2">
                                    <a
                                        href="{{ $myOvertimesUrl }}"
                                        wire:navigate
                                        class="inline-flex items-center justify-center gap-1 rounded-md border border-[#dfe4f1] bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-white/15 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <span>{{ __('hrppn.resources.my_overtime.plural') }}</span>
                                    </a>
                                    <a
                                        href="{{ $myTp1Url }}"
                                        wire:navigate
                                        class="inline-flex items-center justify-center gap-1 rounded-md border border-[#dfe4f1] bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-white/15 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <span>{{ __('hrppn.my_tp1.nav_label') }}</span>
                                    </a>
                                    <a
                                        href="{{ $myClaimsUrl }}"
                                        wire:navigate
                                        class="inline-flex items-center justify-center gap-1 rounded-md border border-[#dfe4f1] bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-white/15 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <span>{{ __('hrppn.resources.my_claim.plural') }}</span>
                                    </a>
                                    <a
                                        href="{{ $myAttendanceUrl }}"
                                        wire:navigate
                                        class="inline-flex items-center justify-center gap-1 rounded-md border border-[#dfe4f1] bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-white/15 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <span>{{ __('hrppn.my_attendance.nav_label') }}</span>
                                    </a>
                                </div>
                                @if ($isSupervisor && $supervisorApprovalsUrl)
                                    <a
                                        href="{{ $supervisorApprovalsUrl }}"
                                        wire:navigate
                                        class="inline-flex w-full items-center justify-center gap-1.5 rounded-md bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700"
                                    >
                                        <x-filament::icon icon="heroicon-o-inbox-arrow-down" class="h-3.5 w-3.5" />
                                        <span>{{ __('hrppn.supervisor_approvals.nav_label') }}</span>
                                    </a>
                                @endif
                            </div>
                        @else
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ __('hrppn.dashboard.no_linked_employee') }}
                            </p>
                        @endif
                    </div>

                    <div class="border-t border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-[#092963] dark:text-white">
                                {{ __('hrppn.dashboard.latest_payslip') }}
                            </h3>
                            <a href="{{ $myPayslipsUrl }}" wire:navigate class="text-xs font-semibold text-[#0665d0] hover:underline dark:text-sky-400">
                                {{ __('hrppn.dashboard.view_all') }}
                            </a>
                        </div>

                        @if ($latestPayslip !== null)
                            <div class="mt-2.5 flex items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                        {{ $latestPayslip->payrollRun->period_label }}
                                    </div>
                                    <div class="text-lg font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                        {{ \App\Support\MoneyHelper::formatCents($latestPayslip->net_salary_sen) }}
                                    </div>
                                </div>
                                <a
                                    href="{{ $latestPayslipPrintUrl }}"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-[#0665d0] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#0552a8]"
                                >
                                    <x-filament::icon icon="heroicon-o-printer" class="h-3.5 w-3.5" />
                                    <span>{{ __('hrppn.dashboard.print_payslip') }}</span>
                                </a>
                            </div>
                        @else
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                {{ __('hrppn.dashboard.no_payslip_yet') }}
                            </p>
                        @endif
                    </div>

                    <div class="border-t border-[#dfe4f1] bg-white px-5 py-3.5 dark:border-white/10 dark:bg-transparent">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-[#092963] dark:text-white">
                                {{ __('hrppn.dashboard.annual_leave_balance') }}
                            </h3>
                            <a href="{{ $myLeavesUrl }}" wire:navigate class="text-xs font-semibold text-[#0665d0] hover:underline dark:text-sky-400">
                                {{ __('hrppn.dashboard.view_all') }}
                            </a>
                        </div>
                        <div class="mt-2.5 flex items-center justify-between gap-2">
                            <div class="text-lg font-extrabold text-[#343a40] tabular-nums dark:text-white">
                                {{ $annualLeaveAvailable !== null ? number_format($annualLeaveAvailable, 1) : '0.0' }}
                                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('hrppn.dashboard.days_unit') }}</span>
                            </div>
                            <a
                                href="{{ $applyLeaveUrl }}"
                                wire:navigate
                                class="inline-flex items-center gap-1.5 rounded-md border border-[#0665d0] bg-white px-3 py-1.5 text-xs font-semibold text-[#0665d0] transition hover:bg-[#0665d0] hover:text-white dark:bg-transparent dark:text-sky-300"
                            >
                                <x-filament::icon icon="heroicon-o-calendar-days" class="h-3.5 w-3.5" />
                                <span>{{ __('hrppn.dashboard.apply_leave') }}</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="rounded-lg border border-[#dfe4f1] bg-white shadow-xs lg:col-span-8 dark:border-white/10 dark:bg-slate-900">
                    <div class="flex items-center justify-between border-b border-[#dfe4f1] bg-[#f6f8fc] px-5 py-3.5 dark:border-white/10 dark:bg-white/5">
                        <h2 class="text-sm font-bold text-[#092963] dark:text-white">
                            {{ __('hrppn.dashboard.weekly_calendar') }}
                        </h2>
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                            {{ $weekStart->locale(app()->getLocale())->translatedFormat('d M') }} – {{ $weekEnd->locale(app()->getLocale())->translatedFormat('d M, Y') }}
                        </span>
                    </div>
                    <div class="overflow-x-auto p-4">
                        <div class="grid min-w-[620px] grid-cols-7 divide-x divide-[#e6ebf5] rounded-lg border border-[#e6ebf5] dark:divide-white/10 dark:border-white/10">
                            @foreach ($calendarDays as $day)
                                <div @class([
                                    'flex min-h-24 flex-col',
                                    'bg-[#f8fafd] dark:bg-white/5' => $day['isRestDay'] && ! $day['isToday'],
                                    'bg-[#edf4fd] dark:bg-[#0665d0]/10' => $day['isToday'],
                                ])>
                                    <div @class([
                                        'border-b border-[#e6ebf5] px-2 py-1.5 text-center text-xs font-bold dark:border-white/10',
                                        'bg-[#0665d0] text-white' => $day['isToday'],
                                        'bg-[#eef2f9] text-[#092963] dark:bg-white/5 dark:text-slate-200' => ! $day['isToday'],
                                    ])>
                                        {{ $day['dateLabel'] }}
                                    </div>
                                    <div class="flex flex-1 flex-col gap-1.5 p-2 text-center">
                                        <span class="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                            {{ $day['isRestDay'] ? __('hrppn.dashboard.rest_day') : __('hrppn.dashboard.working_day') }}
                                        </span>
                                        @foreach ($day['events'] as $evt)
                                            @php
                                                $chipColor = match ($evt['color']) {
                                                    'accent' => 'bg-[#d45f3b] text-white',
                                                    'teal' => 'bg-[#14b8a6] text-white',
                                                    'cobalt' => 'bg-[#0665d0] text-white',
                                                    default => 'bg-[#2a303c] text-white',
                                                };
                                            @endphp
                                            <span class="{{ $chipColor }} rounded px-1.5 py-0.5 text-left text-[10px] font-semibold leading-tight" title="{{ $evt['label'] }}">
                                                {{ \Illuminate\Support\Str::limit($evt['label'], 24) }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
