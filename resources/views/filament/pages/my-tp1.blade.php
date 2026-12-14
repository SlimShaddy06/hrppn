<x-filament-panels::page>
    <div class="space-y-6">
        <form wire:submit="submit" class="space-y-6">
            {{ $this->form }}

            <div class="flex justify-end">
                <x-filament::button type="submit" icon="heroicon-o-paper-airplane">
                    {{ __('hrppn.my_tp1.submit_button') }}
                </x-filament::button>
            </div>
        </form>

        <x-filament::section :heading="__('hrppn.my_tp1.history_heading')">
            @if ($declarations->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.my_tp1.no_history') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('hrppn.resources.tp1.fields.year') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.tp1.fields.total_relief') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.tp1.fields.status') }}</th>
                                <th class="py-2">{{ __('hrppn.resources.profile_update_request.fields.decision_notes') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($declarations as $decl)
                                <tr>
                                    <td class="py-2 pr-4 font-semibold">{{ $decl->year }}</td>
                                    <td class="py-2 pr-4 font-semibold">{{ \App\Support\MoneyHelper::formatCents($decl->total_relief_sen) }}</td>
                                    <td class="py-2 pr-4">
                                        <x-filament::badge :color="$decl->status->getColor()">
                                            {{ $decl->status->getLabel() }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="py-2 text-xs text-gray-600 dark:text-gray-300">{{ $decl->decision_notes ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
