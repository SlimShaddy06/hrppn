<x-filament-panels::page>
    @if ($employment === null || $employee === null)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('hrppn.my_profile.no_linked_employee') }}
            </p>
        </x-filament::section>
    @else
        <div class="space-y-6">
            <x-filament::section :heading="__('hrppn.my_profile.current_info')">
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.dashboard.staff_no') }}</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900 dark:text-white">{{ $employment->staff_no }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.employment.fields.full_name') }}</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900 dark:text-white">{{ $employee->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.profile_update_request.fields.phone') }}</dt>
                        <dd class="mt-0.5 font-medium text-gray-800 dark:text-gray-200">{{ $employee->phone ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('hrppn.resources.profile_update_request.fields.bank_name') }} / {{ __('hrppn.resources.profile_update_request.fields.bank_account_no') }}</dt>
                        <dd class="mt-0.5 font-medium text-gray-800 dark:text-gray-200">
                            {{ $employee->bank_name ?? '-' }} {{ $employee->masked_bank_account !== '-' ? '('.$employee->masked_bank_account.')' : '' }}
                        </dd>
                    </div>
                </dl>

                @if ($employee->emergencyContacts->isNotEmpty() || $employee->children->isNotEmpty())
                    <div class="mt-4 grid grid-cols-1 gap-4 border-t border-gray-100 pt-4 text-xs sm:grid-cols-2 dark:border-gray-800">
                        <div>
                            <div class="font-semibold text-gray-700 dark:text-gray-200">{{ __('hrppn.relations.emergency_contacts.title') }}</div>
                            <ul class="mt-1 space-y-1 text-gray-600 dark:text-gray-400">
                                @forelse ($employee->emergencyContacts as $ec)
                                    <li>{{ $ec->name }} ({{ $ec->relationship }}) — {{ $ec->phone }}</li>
                                @empty
                                    <li>-</li>
                                @endforelse
                            </ul>
                        </div>
                        <div>
                            <div class="font-semibold text-gray-700 dark:text-gray-200">{{ __('hrppn.relations.children.title') }}</div>
                            <ul class="mt-1 space-y-1 text-gray-600 dark:text-gray-400">
                                @forelse ($employee->children as $child)
                                    <li>
                                        {{ $child->name }}
                                        @if ($child->is_studying_tertiary) · IPT @endif
                                        @if ($child->is_disabled) · OKU @endif
                                    </li>
                                @empty
                                    <li>-</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section :heading="__('hrppn.my_profile.form_heading')" :description="__('hrppn.my_profile.form_helper')">
                <form wire:submit="submitRequest" class="space-y-6">
                    {{ $this->form }}

                    <div class="flex justify-end">
                        <x-filament::button type="submit" icon="heroicon-o-paper-airplane">
                            {{ __('hrppn.my_profile.submit_button') }}
                        </x-filament::button>
                    </div>
                </form>
            </x-filament::section>

            <x-filament::section :heading="__('hrppn.my_profile.history_heading')">
                @if ($requests->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.my_profile.no_history') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="py-2 pr-4">{{ __('hrppn.resources.profile_update_request.fields.created_at') }}</th>
                                    <th class="py-2 pr-4">{{ __('hrppn.resources.profile_update_request.fields.changes') }}</th>
                                    <th class="py-2 pr-4">{{ __('hrppn.resources.profile_update_request.fields.status') }}</th>
                                    <th class="py-2 pr-4">{{ __('hrppn.resources.profile_update_request.fields.decision_notes') }}</th>
                                    <th class="py-2 text-right">{{ __('hrppn.common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($requests as $item)
                                    <tr>
                                        <td class="py-2.5 pr-4 whitespace-nowrap text-xs text-gray-600 dark:text-gray-300">
                                            {{ $item->created_at?->timezone('Asia/Kuala_Lumpur')->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="py-2.5 pr-4 text-xs text-gray-800 dark:text-gray-200">
                                            {{ $item->summary }}
                                        </td>
                                        <td class="py-2.5 pr-4 whitespace-nowrap">
                                            <x-filament::badge :color="$item->status->getColor()">
                                                {{ $item->status->getLabel() }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-300">
                                            {{ $item->decision_notes ?? '-' }}
                                        </td>
                                        <td class="py-2.5 text-right whitespace-nowrap">
                                            @if ($item->status === \App\Enums\ProfileUpdateStatus::Pending)
                                                <x-filament::button
                                                    size="xs"
                                                    color="gray"
                                                    wire:click="cancelRequest({{ $item->id }})"
                                                >
                                                    {{ __('hrppn.my_profile.cancel_button') }}
                                                </x-filament::button>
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
