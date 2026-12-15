<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section :heading="__('hrppn.supervisor_approvals.pending_leaves')" :description="__('hrppn.supervisor_approvals.desc')">
            @if ($pendingLeaves->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.supervisor_approvals.none_pending') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('hrppn.resources.leave_application.fields.staff_no') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.leave_application.fields.employee') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.leave_application.fields.start_date') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.leave_application.fields.days_count') }}</th>
                                <th class="py-2 text-right">{{ __('hrppn.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($pendingLeaves as $leave)
                                <tr>
                                    <td class="py-2.5 pr-4 font-semibold">{{ $leave->employment->staff_no }}</td>
                                    <td class="py-2.5 pr-4">{{ $leave->employee->full_name }}</td>
                                    <td class="py-2.5 pr-4">{{ $leave->leaveType->localized_name }}</td>
                                    <td class="py-2.5 pr-4">{{ $leave->start_date->format('d/m/Y') }} – {{ $leave->end_date->format('d/m/Y') }}</td>
                                    <td class="py-2.5 pr-4">{{ number_format($leave->days_count, 1) }}</td>
                                    <td class="py-2.5 text-right whitespace-nowrap">
                                        <div class="inline-flex gap-1.5">
                                            <x-filament::button size="xs" color="success" wire:click="approveLeave({{ $leave->id }})">
                                                {{ __('hrppn.resources.leave_application.actions.approve') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="rejectLeave({{ $leave->id }})">
                                                {{ __('hrppn.resources.leave_application.actions.reject') }}
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('hrppn.supervisor_approvals.pending_overtimes')">
            @if ($pendingOvertimes->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.supervisor_approvals.none_pending') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.staff_no') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.employee') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.work_date') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.hours') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.amount') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.overtime_request.fields.attachment') }}</th>
                                <th class="py-2 text-right">{{ __('hrppn.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($pendingOvertimes as $ot)
                                <tr>
                                    <td class="py-2.5 pr-4 font-semibold">{{ $ot->employment->staff_no }}</td>
                                    <td class="py-2.5 pr-4">{{ $ot->employee->full_name }}</td>
                                    <td class="py-2.5 pr-4">{{ $ot->work_date->format('d/m/Y') }}</td>
                                    <td class="py-2.5 pr-4">{{ number_format($ot->hours, 2) }}</td>
                                    <td class="py-2.5 pr-4 font-semibold">{{ \App\Support\MoneyHelper::formatCents($ot->calculated_amount_sen) }}</td>
                                    <td class="py-2.5 pr-4">
                                        @php
                                            $attachmentUrl = $ot->attachmentSignedUrl();
                                        @endphp
                                        @if ($attachmentUrl !== null)
                                            <a
                                                href="{{ $attachmentUrl }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center rounded-md border border-primary-300 bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 hover:bg-primary-100 dark:border-primary-700 dark:bg-primary-950/60 dark:text-primary-300"
                                            >
                                                {{ __('hrppn.resources.overtime_request.actions.open_attachment') }}
                                            </a>
                                        @else
                                            <span class="text-xs text-gray-400">-</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 text-right whitespace-nowrap">
                                        <div class="inline-flex gap-1.5">
                                            <x-filament::button size="xs" color="success" wire:click="approveOvertime({{ $ot->id }})">
                                                {{ __('hrppn.resources.overtime_request.actions.approve') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="rejectOvertime({{ $ot->id }})">
                                                {{ __('hrppn.resources.overtime_request.actions.reject') }}
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('hrppn.supervisor_approvals.pending_claims')">
            @if ($pendingClaims->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.supervisor_approvals.none_pending') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('hrppn.resources.claim.fields.claim_no') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.claim.fields.employee') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.claim.fields.title') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.claim.fields.total_amount') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.claim.fields.receipts') }}</th>
                                <th class="py-2 text-right">{{ __('hrppn.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($pendingClaims as $claim)
                                <tr>
                                    <td class="py-2.5 pr-4 font-semibold">{{ $claim->claim_no }}</td>
                                    <td class="py-2.5 pr-4">{{ $claim->employee->full_name }}</td>
                                    <td class="py-2.5 pr-4">{{ $claim->title }}</td>
                                    <td class="py-2.5 pr-4 font-semibold">{{ \App\Support\MoneyHelper::formatCents($claim->total_amount_sen) }}</td>
                                    <td class="py-2.5 pr-4">
                                        @php
                                            $receiptLinks = $claim->items
                                                ->filter(fn ($item) => $item->receipt_path !== null)
                                                ->values();
                                        @endphp
                                        @if ($receiptLinks->isEmpty())
                                            <span class="text-xs text-gray-400">{{ __('hrppn.common.none') }}</span>
                                        @else
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($receiptLinks as $idx => $item)
                                                    @php
                                                        $meta = \App\Filament\Resources\Claims\Support\ClaimItemsModalAction::receiptMeta($item);
                                                    @endphp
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
                                    <td class="py-2.5 text-right whitespace-nowrap">
                                        <div class="inline-flex gap-1.5">
                                            <x-filament::button size="xs" color="success" wire:click="approveClaim({{ $claim->id }})">
                                                {{ __('hrppn.resources.claim.actions.approve') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="rejectClaim({{ $claim->id }})">
                                                {{ __('hrppn.resources.claim.actions.reject') }}
                                            </x-filament::button>
                                        </div>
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
