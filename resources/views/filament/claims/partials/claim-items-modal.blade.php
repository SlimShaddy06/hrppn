@php
    use App\Filament\Resources\Claims\Support\ClaimItemsModalAction;
    use App\Support\MoneyHelper;

    $items = $claim->items;
@endphp

<div class="space-y-4 text-sm">
    <div class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-gray-50 p-4 sm:grid-cols-4 dark:border-gray-700 dark:bg-gray-800/50">
        <div>
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.claim.fields.employee') }}</div>
            <div class="mt-0.5 font-semibold text-gray-900 dark:text-white">{{ $claim->employee->full_name }}</div>
            <div class="text-xs text-gray-500">{{ $claim->employment->staff_no }}</div>
        </div>

        <div>
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.payroll_run.fields.month') }} / {{ __('hrppn.resources.payroll_run.fields.year') }}</div>
            <div class="mt-0.5 font-semibold text-gray-900 dark:text-white">{{ sprintf('%02d/%04d', $claim->claim_month, $claim->claim_year) }}</div>
        </div>

        <div>
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.claim.fields.total_amount') }}</div>
            <div class="mt-0.5 text-base font-bold text-primary-600 dark:text-primary-400">{{ MoneyHelper::formatCents($claim->total_amount_sen) }}</div>
        </div>

        <div>
            <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.claim.fields.status') }}</div>
            <div class="mt-0.5 font-semibold text-gray-900 dark:text-white">{{ $claim->status->getLabel() }}</div>
            @if ($claim->decision_notes)
                <div class="mt-0.5 text-xs text-gray-500">{{ $claim->decision_notes }}</div>
            @endif
        </div>
    </div>

    <div class="space-y-3">
        @foreach ($items as $item)
            @php
                $receipt = ClaimItemsModalAction::receiptMeta($item);
            @endphp
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-gray-900 dark:text-white">
                                {{ $item->claimType->localized_name }}
                            </span>
                            <span class="rounded-md bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                {{ $item->expense_date->format('d/m/Y') }}
                            </span>
                            @if ($item->distance_km !== null)
                                <span class="rounded-md bg-sky-50 px-2 py-0.5 text-xs text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">
                                    {{ number_format((float) $item->distance_km, 1) }} km
                                </span>
                            @endif
                        </div>
                        <p class="text-gray-600 dark:text-gray-300">{{ $item->description }}</p>
                    </div>

                    <div class="text-left sm:text-right">
                        <div class="text-base font-bold text-gray-900 dark:text-white">
                            {{ MoneyHelper::formatCents($item->amount_sen) }}
                        </div>
                    </div>
                </div>

                <div class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                    @if ($receipt !== null)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                @if ($receipt['is_image'] && $receipt['exists'])
                                    <a href="{{ $receipt['inline'] }}" target="_blank" rel="noopener noreferrer" class="block overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                                        <img src="{{ $receipt['inline'] }}" alt="{{ $item->description }}" class="h-16 w-16 object-cover" />
                                    </a>
                                @endif
                                <div class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ basename((string) $item->receipt_path) }}
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    href="{{ $receipt['inline'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-500"
                                >
                                    {{ __('hrppn.resources.claim.actions.open_receipt') }}
                                </a>
                                <a
                                    href="{{ $receipt['download'] }}"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                                >
                                    {{ __('hrppn.resources.claim.actions.download_receipt') }}
                                </a>
                            </div>
                        </div>
                    @else
                        <div class="text-xs italic text-gray-400">
                            {{ __('hrppn.resources.claim.hints.no_receipt') }}
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
