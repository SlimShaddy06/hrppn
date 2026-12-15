<x-filament-panels::page>
    @if ($employment === null)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('hrppn.my_profile.no_linked_employee') }}
            </p>
        </x-filament::section>
    @else
        <div class="space-y-6">
            <form wire:submit="submit" class="space-y-4">
                {{ $this->form }}

                <div class="flex justify-end">
                    <x-filament::button type="submit" color="primary" icon="heroicon-o-paper-airplane">
                        {{ __('hrppn.apply_time_off.submit_button') }}
                    </x-filament::button>
                </div>
            </form>

            <x-filament::section :heading="__('hrppn.apply_time_off.history_heading')">
                @if ($applications->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        {{ __('hrppn.apply_time_off.no_history') }}
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs sm:text-sm">
                            <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-white/10 dark:text-slate-400">
                                <tr>
                                    <th class="py-2.5 pr-4">{{ __('hrppn.apply_time_off.work_date') }}</th>
                                    <th class="py-2.5 pr-4">{{ __('hrppn.resources.leave_application.fields.half_day_period') }}</th>
                                    <th class="py-2.5 pr-4">{{ __('hrppn.resources.leave_application.fields.leave_type') }}</th>
                                    <th class="py-2.5 pr-4">{{ __('hrppn.resources.leave_application.fields.reason') }}</th>
                                    <th class="py-2.5 pr-4">{{ __('hrppn.resources.leave_application.fields.status') }}</th>
                                    <th class="py-2.5 text-right">{{ __('hrppn.common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                @foreach ($applications as $app)
                                    <tr>
                                        <td class="py-3 pr-4 whitespace-nowrap font-medium text-slate-900 dark:text-white">{{ $app->start_date->format('d/m/Y') }}</td>
                                        <td class="py-3 pr-4 text-slate-600 dark:text-slate-300">{{ $app->half_day_period?->getLabel() ?? '-' }}</td>
                                        <td class="py-3 pr-4 text-slate-600 dark:text-slate-300">{{ $app->leaveType->localized_name }}</td>
                                        <td class="max-w-xs py-3 pr-4 text-slate-600 dark:text-slate-300">{{ $app->reason ?: '-' }}</td>
                                        <td class="py-3 pr-4">
                                            <x-filament::badge :color="$app->status->getColor()">
                                                {{ $app->status->getLabel() }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="py-3 text-right whitespace-nowrap">
                                            @if ($app->status === \App\Enums\LeaveStatus::Pending)
                                                <x-filament::button
                                                    size="xs"
                                                    color="danger"
                                                    wire:click="cancelRequest({{ $app->getKey() }})"
                                                    wire:confirm="{{ __('hrppn.apply_time_off.cancel_confirm') }}"
                                                >
                                                    {{ __('hrppn.resources.leave_application.actions.cancel') }}
                                                </x-filament::button>
                                            @else
                                                <span class="text-xs text-slate-400">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
