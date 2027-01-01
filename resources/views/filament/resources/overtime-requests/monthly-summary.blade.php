@php
    $periods = $this->getAvailablePeriods();
    $overview = $this->getMonthlyOverview();
    $fmt = fn (int $sen): string => \App\Support\MoneyHelper::formatCents($sen);
@endphp

<div class="mb-5 space-y-4">
    {{-- Month Picker Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div>
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">
                Ringkasan OT — {{ $overview['period_label'] }}
            </h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Pilih bulan untuk lihat jumlah OT diluluskan, jam tiap staf, dan jumlah keseluruhan RM.
            </p>
        </div>

        <div class="w-full sm:w-56">
            <select
                wire:model.live="selectedPeriod"
                class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-white/15 dark:bg-gray-800 dark:text-white"
            >
                @foreach ($periods as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- 4 Clear KPI Summary Cards --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-sm dark:border-emerald-800/60 dark:bg-emerald-950/30">
            <div class="text-xs font-semibold text-emerald-700 dark:text-emerald-300">OT Diluluskan</div>
            <div class="mt-1 text-2xl font-bold tabular-nums text-emerald-900 dark:text-emerald-100">
                {{ $overview['approved_count'] }} <span class="text-xs font-medium">rekod</span>
            </div>
            <div class="mt-0.5 text-xs tabular-nums text-emerald-700 dark:text-emerald-400">
                {{ $fmt($overview['approved_sen']) }}
            </div>
        </div>

        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 shadow-sm dark:border-amber-800/60 dark:bg-amber-950/30">
            <div class="text-xs font-semibold text-amber-800 dark:text-amber-300">Menunggu Kelulusan</div>
            <div class="mt-1 text-2xl font-bold tabular-nums text-amber-900 dark:text-amber-100">
                {{ $overview['pending_count'] }} <span class="text-xs font-medium">rekod</span>
            </div>
            <div class="mt-0.5 text-xs tabular-nums text-amber-700 dark:text-amber-400">
                {{ $fmt($overview['pending_sen']) }}
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Jumlah Jam OT</div>
            <div class="mt-1 text-2xl font-bold tabular-nums text-gray-900 dark:text-white">
                {{ number_format($overview['approved_hours'], 2) }} <span class="text-xs font-medium text-gray-500">jam</span>
            </div>
            <div class="mt-0.5 text-xs tabular-nums text-gray-500 dark:text-gray-400">
                Termasuk menunggu: {{ number_format($overview['total_hours'], 2) }} jam
            </div>
        </div>

        <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-4 shadow-sm dark:border-blue-800/60 dark:bg-blue-950/30">
            <div class="text-xs font-semibold text-blue-800 dark:text-blue-300">Jumlah Keseluruhan (Diluluskan)</div>
            <div class="mt-1 text-2xl font-bold tabular-nums text-blue-950 dark:text-blue-100">
                {{ $fmt($overview['approved_sen']) }}
            </div>
            <div class="mt-0.5 text-xs tabular-nums text-blue-700 dark:text-blue-400">
                Termasuk menunggu: {{ $fmt($overview['total_sen']) }}
            </div>
        </div>
    </div>

    {{-- Per-Staff Monthly Breakdown Table --}}
    @if (count($overview['by_staff']) > 0)
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-200 bg-slate-50 px-4 py-2.5 text-xs font-bold uppercase tracking-wide text-slate-700 dark:border-white/10 dark:bg-slate-800/60 dark:text-slate-200">
                Ringkasan Jam &amp; Amaun Mengikut Staf ({{ $overview['period_label'] }})
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-gray-200 bg-gray-50 text-[11px] uppercase text-gray-600 dark:border-white/10 dark:bg-gray-800/40 dark:text-gray-300">
                        <tr>
                            <th class="px-4 py-2">No. Staf</th>
                            <th class="px-4 py-2">Nama Staf</th>
                            <th class="px-4 py-2 text-center">Bil. OT</th>
                            <th class="px-4 py-2 text-center">Diluluskan</th>
                            <th class="px-4 py-2 text-center">Menunggu</th>
                            <th class="px-4 py-2 text-right">Jam (Lulus)</th>
                            <th class="px-4 py-2 text-right">Jumlah Jam</th>
                            <th class="px-4 py-2 text-right">RM (Diluluskan)</th>
                            <th class="px-4 py-2 text-right">Jumlah RM</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($overview['by_staff'] as $s)
                            <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="whitespace-nowrap px-4 py-2 font-semibold text-gray-800 dark:text-gray-100">{{ $s['staff_no'] }}</td>
                                <td class="px-4 py-2 font-medium text-gray-900 dark:text-white">{{ $s['employee_name'] }}</td>
                                <td class="px-4 py-2 text-center tabular-nums">{{ $s['total_count'] }}</td>
                                <td class="px-4 py-2 text-center">
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                        {{ $s['approved_count'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-2 text-center">
                                    @if ($s['pending_count'] > 0)
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                            {{ $s['pending_count'] }}
                                        </span>
                                    @else
                                        <span class="text-gray-400">0</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-400">
                                    {{ number_format($s['approved_hours'], 2) }} jam
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-gray-700 dark:text-gray-300">
                                    {{ number_format($s['total_hours'], 2) }} jam
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">
                                    {{ $fmt($s['approved_sen']) }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right font-bold tabular-nums text-gray-900 dark:text-white">
                                    {{ $fmt($s['total_sen']) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 bg-slate-100 font-bold dark:border-white/15 dark:bg-slate-800">
                        <tr>
                            <td colspan="2" class="px-4 py-2 text-gray-900 dark:text-white">Σ JUMLAH KESELURUHAN</td>
                            <td class="px-4 py-2 text-center tabular-nums">{{ $overview['total_count'] }}</td>
                            <td class="px-4 py-2 text-center tabular-nums text-emerald-700 dark:text-emerald-400">{{ $overview['approved_count'] }}</td>
                            <td class="px-4 py-2 text-center tabular-nums text-amber-700 dark:text-amber-400">{{ $overview['pending_count'] }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-400">
                                {{ number_format($overview['approved_hours'], 2) }} jam
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">
                                {{ number_format($overview['total_hours'], 2) }} jam
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-emerald-700 dark:text-emerald-400">
                                {{ $fmt($overview['approved_sen']) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">
                                {{ $fmt($overview['total_sen']) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-5 text-center text-xs text-gray-500 dark:border-white/15 dark:bg-gray-900 dark:text-gray-400">
            Tiada rekod OT bagi bulan <strong>{{ $overview['period_label'] }}</strong>.
        </div>
    @endif

    <div class="pt-1 text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300">
        Senarai Terperinci Setiap Permohonan OT ({{ $overview['period_label'] }})
    </div>
</div>
