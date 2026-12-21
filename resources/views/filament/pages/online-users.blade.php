<x-filament-panels::page>
    <div wire:poll.30s class="space-y-6">
        {{-- KPI Summary Strip --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-[#202530]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                        {{ __('hrppn.online_users.stats.online_now', ['minutes' => $windowMinutes]) }}
                    </span>
                    <span class="inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500 ring-4 ring-emerald-500/20"></span>
                </div>
                <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums dark:text-white">
                    {{ $onlineCount }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-[#202530]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                        {{ __('hrppn.online_users.stats.active_last_two_minutes') }}
                    </span>
                    <x-filament::icon icon="heroicon-o-bolt" class="h-4 w-4 text-primary-600 dark:text-primary-400" />
                </div>
                <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums dark:text-white">
                    {{ $activeNowCount }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-[#202530]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                        {{ __('hrppn.online_users.stats.today_logins') }}
                    </span>
                    <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" class="h-4 w-4 text-amber-600 dark:text-amber-400" />
                </div>
                <p class="mt-2 text-2xl font-bold text-slate-900 tabular-nums dark:text-white">
                    {{ $todayLoginsCount }}
                </p>
            </div>
        </div>

        {{-- Active / Online Users Table --}}
        <x-filament::section>
            <x-slot name="heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>{{ __('hrppn.online_users.sections.online_list') }}</span>
                </div>
            </x-slot>

            <x-slot name="description">
                {{ __('hrppn.online_users.sections.online_list_desc') }}
            </x-slot>

            <x-slot name="headerEnd">
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        wire:model.live="windowMinutes"
                        aria-label="{{ __('hrppn.online_users.filters.window_label') }}"
                        class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 dark:border-white/15 dark:bg-slate-900 dark:text-slate-200"
                    >
                        <option value="5">{{ __('hrppn.online_users.filters.minutes', ['minutes' => 5]) }}</option>
                        <option value="15">{{ __('hrppn.online_users.filters.minutes', ['minutes' => 15]) }}</option>
                        <option value="30">{{ __('hrppn.online_users.filters.minutes', ['minutes' => 30]) }}</option>
                        <option value="60">{{ __('hrppn.online_users.filters.minutes', ['minutes' => 60]) }}</option>
                    </select>

                    <x-filament::button
                        type="button"
                        size="sm"
                        color="gray"
                        icon="heroicon-o-arrow-path"
                        wire:click="refreshList"
                    >
                        {{ __('hrppn.online_users.actions.refresh') }}
                    </x-filament::button>
                </div>
            </x-slot>

            @if ($rows === [])
                <div class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.online_users.empty_online') }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full divide-y divide-slate-200 text-left text-sm dark:divide-white/10">
                        <thead>
                            <tr class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.status') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.user') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.role_branch') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.ip_device') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.last_login') }}</th>
                                <th class="py-2.5">{{ __('hrppn.online_users.columns.last_activity') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($rows as $row)
                                <tr class="align-top">
                                    <td class="py-3 pr-4 whitespace-nowrap">
                                        @if ($row['is_very_recent'])
                                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-400/30">
                                                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                                                {{ __('hrppn.online_users.status.online') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-600/20 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-400/30">
                                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                                {{ __('hrppn.online_users.status.idle') }}
                                            </span>
                                        @endif
                                    </td>

                                    <td class="py-3 pr-4">
                                        <div class="font-semibold text-slate-900 dark:text-white">
                                            {{ $row['name'] }}
                                            @if ($row['is_current_user'])
                                                <span class="ml-1 rounded bg-primary-50 px-1.5 py-0.5 text-[10px] font-semibold text-primary-700 dark:bg-primary-500/20 dark:text-primary-300">
                                                    {{ __('hrppn.online_users.you') }}
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400">
                                            {{ $row['email'] }}
                                        </div>
                                    </td>

                                    <td class="py-3 pr-4">
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($row['roles'] as $role)
                                                <span class="inline-flex rounded-md bg-primary-50 px-2 py-0.5 text-[11px] font-semibold text-primary-700 dark:bg-primary-500/15 dark:text-primary-300">
                                                    {{ $role }}
                                                </span>
                                            @empty
                                                <span class="text-xs text-slate-400">-</span>
                                            @endforelse
                                        </div>
                                        @if ($row['branches'] !== [])
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                @foreach ($row['branches'] as $branchCode)
                                                    <span class="inline-flex rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                        {{ $branchCode }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>

                                    <td class="py-3 pr-4">
                                        <div class="font-mono text-xs text-slate-700 dark:text-slate-200">
                                            {{ $row['ip_address'] }}
                                        </div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400">
                                            {{ $row['device'] }}
                                            @if ($row['sessions_count'] > 1)
                                                • {{ $row['sessions_count'] }} {{ __('hrppn.online_users.sessions_suffix') }}
                                            @endif
                                        </div>
                                    </td>

                                    <td class="py-3 pr-4 text-xs whitespace-nowrap text-slate-600 dark:text-slate-300">
                                        {{ $row['last_login_formatted'] }}
                                    </td>

                                    <td class="py-3 whitespace-nowrap">
                                        <div class="text-xs font-medium text-slate-900 dark:text-white">
                                            {{ $row['last_activity_human'] }}
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ $row['last_activity_formatted'] }}
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Recent Authentication Events --}}
        <x-filament::section :heading="__('hrppn.online_users.sections.recent_logs')" :description="__('hrppn.online_users.sections.recent_logs_desc')">
            @if ($recentAuthLogs === [])
                <div class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                    {{ __('hrppn.online_users.empty_logs') }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full divide-y divide-slate-200 text-left text-sm dark:divide-white/10">
                        <thead>
                            <tr class="text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.event') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.user') }}</th>
                                <th class="py-2.5 pr-4">{{ __('hrppn.online_users.columns.ip_device') }}</th>
                                <th class="py-2.5">{{ __('hrppn.online_users.columns.time') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($recentAuthLogs as $log)
                                @php
                                    $eventBadgeClass = match ($log['event']) {
                                        'user_logged_in' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                                        'user_logged_out' => 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300',
                                        'session_expired' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
                                        'user_login_failed' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
                                        default => 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300',
                                    };
                                    $eventLabel = match ($log['event']) {
                                        'user_logged_in' => __('hrppn.online_users.events.user_logged_in'),
                                        'user_logged_out' => __('hrppn.online_users.events.user_logged_out'),
                                        'session_expired' => __('hrppn.online_users.events.session_expired'),
                                        'user_login_failed' => __('hrppn.online_users.events.user_login_failed'),
                                        default => $log['event'],
                                    };
                                @endphp
                                <tr>
                                    <td class="py-2.5 pr-4 whitespace-nowrap">
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $eventBadgeClass }}">
                                            {{ $eventLabel }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 pr-4">
                                        <div class="font-medium text-slate-900 dark:text-white">{{ $log['user_name'] }}</div>
                                        @if ($log['user_email'] !== '' && $log['user_email'] !== $log['user_name'])
                                            <div class="text-xs text-slate-500 dark:text-slate-400">{{ $log['user_email'] }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-4">
                                        <div class="font-mono text-xs text-slate-700 dark:text-slate-200">{{ $log['ip'] }}</div>
                                        @if ($log['device'] !== '-')
                                            <div class="text-xs text-slate-500 dark:text-slate-400">{{ $log['device'] }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2.5 whitespace-nowrap">
                                        <div class="text-xs font-medium text-slate-900 dark:text-white">{{ $log['created_at_human'] }}</div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $log['created_at_formatted'] }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
