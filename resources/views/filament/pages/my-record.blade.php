<x-filament-panels::page>
    @php
        $badgeColorClasses = [
            'success' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950/60 dark:text-emerald-300 dark:ring-emerald-500/30',
            'warning' => 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-950/60 dark:text-amber-300 dark:ring-amber-500/30',
            'danger' => 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-950/60 dark:text-rose-300 dark:ring-rose-500/30',
            'info' => 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-950/60 dark:text-sky-300 dark:ring-sky-500/30',
            'primary' => 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-950/60 dark:text-blue-300 dark:ring-blue-500/30',
            'gray' => 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600/30',
        ];
    @endphp

    @if ($employment === null)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('hrppn.my_profile.no_linked_employee') }}
            </p>
        </x-filament::section>
    @else
        <div class="space-y-5">
            {{-- Primary Horizontal Underline Navigation Tabs --}}
            <div class="border-b border-slate-200 dark:border-white/10">
                <nav class="-mb-px flex gap-6 overflow-x-auto" aria-label="My Record Sections">
                    @foreach ($primaryTabs as $tabKey => $tabLabel)
                        @php $isActive = $activeTab === $tabKey; @endphp
                        <button
                            type="button"
                            wire:click="setActiveTab('{{ $tabKey }}')"
                            class="whitespace-nowrap border-b-2 pb-3 pt-1 text-sm transition-colors cursor-pointer {{ $isActive
                                ? 'border-[#0f2b5b] font-semibold text-[#0f2b5b] dark:border-primary-400 dark:text-primary-300'
                                : 'border-transparent font-medium text-slate-500 hover:border-slate-300 hover:text-slate-700 dark:text-slate-400 dark:hover:border-white/20 dark:hover:text-slate-200' }}"
                        >
                            {{ $tabLabel }}
                        </button>
                    @endforeach
                </nav>
            </div>

            {{-- Main White Content Card --}}
            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-white/10 dark:bg-[#202530]">
                <div
                    wire:loading.delay.shortest
                    wire:target="setActiveTab,setPaymentSubTab,applyFilters,resetFilters,search"
                    aria-hidden="true"
                    class="absolute inset-0 z-20 bg-white/85 p-5 backdrop-blur-[1px] dark:bg-[#202530]/85"
                >
                    <div class="flex flex-col gap-3">
                        <div class="hrppn-skel-bar h-5 w-44 rounded"></div>
                        @for ($r = 0; $r < 5; $r++)
                            <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-3 dark:border-white/5">
                                <div class="hrppn-skel-bar h-4 w-1/3 rounded"></div>
                                <div class="hrppn-skel-bar h-4 w-24 rounded"></div>
                                <div class="hrppn-skel-bar h-6 w-20 rounded-full"></div>
                            </div>
                        @endfor
                    </div>
                </div>
                @if ($activeTab === 'payment')
                    {{-- Payment Secondary Sub-Tabs --}}
                    <div class="border-b border-slate-200 px-5 pt-4 sm:px-6 dark:border-white/10">
                        <nav class="-mb-px flex gap-6 overflow-x-auto" aria-label="Payment Record Sub-sections">
                            @foreach ($paymentSubTabs as $subKey => $subLabel)
                                @php $isSubActive = $paymentSubTab === $subKey; @endphp
                                <button
                                    type="button"
                                    wire:click="setPaymentSubTab('{{ $subKey }}')"
                                    class="whitespace-nowrap border-b-2 pb-3 text-sm transition-colors cursor-pointer {{ $isSubActive
                                        ? 'border-[#0f2b5b] font-semibold text-[#0f2b5b] dark:border-primary-400 dark:text-primary-300'
                                        : 'border-transparent font-medium text-slate-500 hover:border-slate-300 hover:text-slate-700 dark:text-slate-400 dark:hover:border-white/20 dark:hover:text-slate-200' }}"
                                >
                                    {{ $subLabel }}
                                </button>
                            @endforeach
                        </nav>
                    </div>
                @else
                    {{-- Section Heading --}}
                    <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-white/10">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                            {{ __('hrppn.my_record.headings.' . $activeTab) }}
                        </h2>
                    </div>

                    {{-- Filters Panel --}}
                    <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-white/10">
                        <div class="mb-3 flex items-center justify-between">
                            <span class="text-xs font-bold tracking-wide text-slate-800 dark:text-slate-200">
                                {{ __('hrppn.my_record.filters.title') }}
                            </span>
                            <button
                                type="button"
                                wire:click="resetFilters"
                                class="text-xs font-semibold text-rose-600 hover:underline dark:text-rose-400 cursor-pointer"
                            >
                                {{ __('hrppn.my_record.filters.reset') }}
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {{-- Date Period --}}
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {{ __('hrppn.my_record.filters.date_period') }}
                                </label>
                                <div class="grid grid-cols-2 gap-2">
                                    <input
                                        type="date"
                                        wire:model="draftDateFrom"
                                        aria-label="{{ __('hrppn.my_record.filters.date_from') }}"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-800 shadow-2xs focus:border-[#0f2b5b] focus:outline-none dark:border-white/15 dark:bg-slate-900 dark:text-slate-100"
                                    />
                                    <input
                                        type="date"
                                        wire:model="draftDateTo"
                                        aria-label="{{ __('hrppn.my_record.filters.date_to') }}"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-800 shadow-2xs focus:border-[#0f2b5b] focus:outline-none dark:border-white/15 dark:bg-slate-900 dark:text-slate-100"
                                    />
                                </div>
                            </div>

                            {{-- Type Dropdown (when supported for current tab) --}}
                            @if (! empty($typeOptions))
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                        {{ __('hrppn.my_record.filters.type_label.' . $activeTab) }}
                                    </label>
                                    <select
                                        wire:model="draftType"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 shadow-2xs focus:border-[#0f2b5b] focus:outline-none dark:border-white/15 dark:bg-slate-900 dark:text-slate-100"
                                    >
                                        <option value="">{{ __('hrppn.my_record.filters.all_type.' . $activeTab) }}</option>
                                        @foreach ($typeOptions as $optValue => $optLabel)
                                            <option value="{{ $optValue }}">{{ $optLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            {{-- Status Dropdown --}}
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {{ __('hrppn.my_record.filters.status_label.' . $activeTab) }}
                                </label>
                                <select
                                    wire:model="draftStatus"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 shadow-2xs focus:border-[#0f2b5b] focus:outline-none dark:border-white/15 dark:bg-slate-900 dark:text-slate-100"
                                >
                                    <option value="">{{ __('hrppn.my_record.filters.all_status.' . $activeTab) }}</option>
                                    @foreach ($statusOptions as $stValue => $stLabel)
                                        <option value="{{ $stValue }}">{{ $stLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mt-4 flex justify-end">
                            <button
                                type="button"
                                wire:click="applyFilters"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-[#0f2b5b] px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-[#183d7e] cursor-pointer dark:bg-primary-600 dark:hover:bg-primary-500"
                            >
                                <x-filament::icon icon="heroicon-o-funnel" class="h-4 w-4" />
                                <span>{{ __('hrppn.my_record.filters.apply') }}</span>
                            </button>
                        </div>
                    </div>
                @endif

                {{-- Table Toolbar (Search on right) --}}
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5 sm:px-6 dark:border-white/5">
                    <div class="text-xs font-medium text-slate-500 dark:text-slate-400">
                        {{ trans_choice('hrppn.my_record.record_count', $records->count(), ['count' => $records->count()]) }}
                    </div>

                    <div class="relative w-full max-w-xs">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-4 w-4" />
                        </span>
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="{{ __('hrppn.my_record.search_placeholder') }}"
                            class="w-full rounded-lg border border-slate-200 bg-white py-1.5 pl-9 pr-3 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0f2b5b] focus:outline-none dark:border-white/15 dark:bg-slate-900 dark:text-slate-100"
                        />
                    </div>
                </div>

                {{-- Records Body or Empty State --}}
                @if ($records->isEmpty())
                    <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                        <div class="mb-4 flex h-16 w-24 items-center justify-center rounded-xl bg-slate-50/80 dark:bg-white/5">
                            <svg class="h-12 w-16 text-slate-300 dark:text-slate-600" viewBox="0 0 80 56" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <rect x="10" y="6" width="52" height="22" rx="4" fill="currentColor" opacity="0.35"/>
                                <circle cx="20" cy="17" r="4" fill="#0d9488" opacity="0.45"/>
                                <rect x="28" y="13" width="26" height="3" rx="1.5" fill="currentColor" opacity="0.55"/>
                                <rect x="28" y="19" width="18" height="2.5" rx="1.25" fill="currentColor" opacity="0.4"/>
                                <rect x="18" y="28" width="52" height="22" rx="4" fill="currentColor" opacity="0.55"/>
                                <circle cx="28" cy="39" r="4" fill="#0d9488" opacity="0.55"/>
                                <rect x="36" y="35" width="26" height="3" rx="1.5" fill="currentColor" opacity="0.7"/>
                                <rect x="36" y="41" width="18" height="2.5" rx="1.25" fill="currentColor" opacity="0.5"/>
                            </svg>
                        </div>
                        <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">
                            {{ __('hrppn.my_record.empty.title') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">
                            {{ __('hrppn.my_record.empty.subtitle') }}
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        @if ($activeTab === 'leave')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.start_date') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.end_date') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.days_count') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.reason') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.status') }}</th>
                                        <th class="px-5 py-3 text-right font-semibold">{{ __('hrppn.my_record.columns.document') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $item)
                                        @php $badgeClass = $badgeColorClasses[$item->status->getColor()] ?? $badgeColorClasses['gray']; @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-medium text-slate-900 dark:text-white">{{ $item->leaveType->localized_name }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $item->start_date->format('d/m/Y') }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $item->end_date->format('d/m/Y') }}</td>
                                            <td class="px-4 py-3 font-semibold text-slate-800 dark:text-slate-200">{{ number_format((float) $item->days_count, 1) }}</td>
                                            <td class="max-w-xs px-4 py-3 text-slate-600 dark:text-slate-300">{{ $item->reason ?: '-' }}</td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $item->status->getLabel() }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                                @if (filled($item->supporting_document_path))
                                                    <a
                                                        href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('leave-applications.document', now()->addMinutes(30), ['application' => $item->getKey()]) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center gap-1 rounded-md border border-primary-300 bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:border-primary-700 dark:bg-primary-950/60 dark:text-primary-300"
                                                    >
                                                        {{ __('hrppn.my_record.actions.download') }}
                                                    </a>
                                                @else
                                                    <span class="text-slate-400">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'timeoff')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.date') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.half_day_period') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.days_count') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.reason') }}</th>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.leave_application.fields.status') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $item)
                                        @php $badgeClass = $badgeColorClasses[$item->status->getColor()] ?? $badgeColorClasses['gray']; @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-medium text-slate-900 dark:text-white">{{ $item->leaveType->localized_name }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $item->start_date->format('d/m/Y') }}</td>
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $item->half_day_period?->getLabel() ?? '-' }}</td>
                                            <td class="px-4 py-3 font-semibold text-slate-800 dark:text-slate-200">{{ number_format((float) $item->days_count, 1) }}</td>
                                            <td class="max-w-xs px-4 py-3 text-slate-600 dark:text-slate-300">{{ $item->reason ?: '-' }}</td>
                                            <td class="px-5 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $item->status->getLabel() }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'expenses')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.claim_no') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.title') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.period') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.total_amount') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.status') }}</th>
                                        <th class="px-5 py-3 text-right font-semibold">{{ __('hrppn.resources.claim.fields.receipts') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $claim)
                                        @php
                                            $badgeClass = $badgeColorClasses[$claim->status->getColor()] ?? $badgeColorClasses['gray'];
                                            $receiptItems = $claim->items->filter(fn ($ci) => filled($ci->receipt_path));
                                        @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-semibold text-primary-700 dark:text-primary-300">{{ $claim->claim_no }}</td>
                                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-white">{{ $claim->title }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ sprintf('%02d/%04d', $claim->claim_month, $claim->claim_year) }}</td>
                                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ \App\Support\MoneyHelper::formatCents($claim->total_amount_sen) }}</td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $claim->status->getLabel() }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-3 text-right">
                                                @if ($receiptItems->isEmpty())
                                                    <span class="text-slate-400">-</span>
                                                @else
                                                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                                                        @foreach ($receiptItems as $idx => $ci)
                                                            @php $meta = \App\Filament\Resources\Claims\Support\ClaimItemsModalAction::receiptMeta($ci); @endphp
                                                            @if ($meta !== null)
                                                                <a
                                                                    href="{{ $meta['inline'] }}"
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    class="inline-flex items-center rounded-md border border-primary-300 bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:border-primary-700 dark:bg-primary-950/60 dark:text-primary-300"
                                                                >
                                                                    {{ __('hrppn.resources.claim.actions.open_receipt') }} #{{ $idx + 1 }}
                                                                </a>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'overtime')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.work_date') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.day_type') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.hours') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.amount') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.reason') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.overtime_request.fields.status') }}</th>
                                        <th class="px-5 py-3 text-right font-semibold">{{ __('hrppn.resources.overtime_request.fields.attachment') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $ot)
                                        @php
                                            $badgeClass = $badgeColorClasses[$ot->status->getColor()] ?? $badgeColorClasses['gray'];
                                            $otAttachmentUrl = $ot->attachmentSignedUrl();
                                        @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 whitespace-nowrap font-medium text-slate-900 dark:text-white">{{ $ot->work_date->format('d/m/Y') }}</td>
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $ot->day_type->getLabel() }}</td>
                                            <td class="px-4 py-3 font-semibold text-slate-800 dark:text-slate-200">{{ number_format((float) $ot->hours, 2) }}</td>
                                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ \App\Support\MoneyHelper::formatCents($ot->calculated_amount_sen) }}</td>
                                            <td class="max-w-xs px-4 py-3 text-slate-600 dark:text-slate-300">{{ $ot->reason ?: '-' }}</td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $ot->status->getLabel() }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                                @if ($otAttachmentUrl !== null)
                                                    <a
                                                        href="{{ $otAttachmentUrl }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center rounded-md border border-primary-300 bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:border-primary-700 dark:bg-primary-950/60 dark:text-primary-300"
                                                    >
                                                        {{ __('hrppn.resources.overtime_request.actions.open_attachment') }}
                                                    </a>
                                                @else
                                                    <span class="text-slate-400">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'attendance')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.attendance_log.fields.work_date') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.attendance_log.fields.clock_in') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.attendance_log.fields.clock_out') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.attendance_log.fields.status') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.late_early') }}</th>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.my_record.columns.notes') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $att)
                                        @php $badgeClass = $badgeColorClasses[$att->status->getColor()] ?? $badgeColorClasses['gray']; @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 whitespace-nowrap font-medium text-slate-900 dark:text-white">{{ $att->work_date->format('d/m/Y') }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $att->clock_in_at?->timezone('Asia/Kuala_Lumpur')->format('H:i') ?? '-' }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $att->clock_out_at?->timezone('Asia/Kuala_Lumpur')->format('H:i') ?? '-' }}</td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $att->status->getLabel() }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">
                                                {{ $att->late_minutes }} / {{ $att->early_leave_minutes }} min
                                            </td>
                                            <td class="px-5 py-3 text-slate-600 dark:text-slate-300">{{ $att->notes ?: '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'payment' && $paymentSubTab === 'salary_payroll')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.period') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.branch') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.basic_salary') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.gross_pay') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.total_deductions') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.net_pay') }}</th>
                                        <th class="px-5 py-3 text-right font-semibold">{{ __('hrppn.common.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $payslip)
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-semibold text-slate-900 dark:text-white">{{ $payslip->payrollRun->period_label }}</td>
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $payslip->branch->code }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ \App\Support\MoneyHelper::formatCents($payslip->basic_salary_sen) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ \App\Support\MoneyHelper::formatCents($payslip->gross_salary_sen) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-rose-600 dark:text-rose-400">{{ \App\Support\MoneyHelper::formatCents($payslip->total_deductions_sen) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap font-bold text-emerald-700 dark:text-emerald-300">{{ \App\Support\MoneyHelper::formatCents($payslip->net_salary_sen) }}</td>
                                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                                <div class="inline-flex gap-1.5">
                                                    <a
                                                        href="{{ route('payroll.payslip.print', ['payrollItem' => $payslip->getKey()]) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-white/15 dark:bg-slate-800 dark:text-slate-200"
                                                    >
                                                        {{ __('hrppn.my_record.actions.print') }}
                                                    </a>
                                                    <a
                                                        href="{{ route('payroll.payslip.pdf', ['payrollItem' => $payslip->getKey()]) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center rounded-md border border-primary-300 bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:border-primary-700 dark:bg-primary-950/60 dark:text-primary-300"
                                                    >
                                                        PDF
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'payment' && $paymentSubTab === 'payment_voucher')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.claim_no') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.title') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.period') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.payment_mode') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.total_amount') }}</th>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.claim.fields.status') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $voucher)
                                        @php $badgeClass = $badgeColorClasses[$voucher->status->getColor()] ?? $badgeColorClasses['gray']; @endphp
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-semibold text-primary-700 dark:text-primary-300">{{ $voucher->claim_no }}</td>
                                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-white">{{ $voucher->title }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ sprintf('%02d/%04d', $voucher->claim_month, $voucher->claim_year) }}</td>
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                                {{ $voucher->pay_with_payroll ? __('hrppn.my_record.payment_mode.with_payroll') : __('hrppn.my_record.payment_mode.separate_voucher') }}
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap font-bold text-slate-900 dark:text-white">{{ \App\Support\MoneyHelper::formatCents($voucher->total_amount_sen) }}</td>
                                            <td class="px-5 py-3">
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClass }}">
                                                    {{ $voucher->status->getLabel() }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($activeTab === 'payment' && $paymentSubTab === 'yearly_statement')
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50/80 text-xs uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3 font-semibold">{{ __('hrppn.resources.payroll_run.fields.year') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.months_paid') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.gross_pay') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.epf_employee') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.socso_eis') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.my_record.columns.pcb_zakat') }}</th>
                                        <th class="px-4 py-3 font-semibold">{{ __('hrppn.resources.my_payslip.fields.net_pay') }}</th>
                                        <th class="px-5 py-3 text-right font-semibold">{{ __('hrppn.my_record.columns.ea_form') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach ($records as $stmt)
                                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/5">
                                            <td class="px-5 py-3 font-bold text-slate-900 dark:text-white">{{ $stmt['year'] }}</td>
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $stmt['months_count'] }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-700 dark:text-slate-200">{{ \App\Support\MoneyHelper::formatCents($stmt['gross_sen']) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ \App\Support\MoneyHelper::formatCents($stmt['epf_employee_sen']) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ \App\Support\MoneyHelper::formatCents($stmt['socso_eis_sen']) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ \App\Support\MoneyHelper::formatCents($stmt['pcb_zakat_sen']) }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap font-bold text-emerald-700 dark:text-emerald-300">{{ \App\Support\MoneyHelper::formatCents($stmt['net_sen']) }}</td>
                                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                                <a
                                                    href="{{ route('payroll.employment.borang-ea', ['employment' => $stmt['employment_id'], 'year' => $stmt['year']]) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center rounded-md border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                                                >
                                                    {{ __('hrppn.my_record.actions.download_ea') }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</x-filament-panels::page>
