<x-filament-panels::page>
    @if ($employment === null || $employee === null)
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ __('hrppn.my_profile.no_linked_employee') }}
            </p>
        </x-filament::section>
    @else
        @php
            $employee->ensurePhotoExistsOnDisk();
            $photoUrl = filled($employee->photo_path)
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($employee->photo_path)
                : null;
            $initials = collect(preg_split('/\s+/', trim((string) $employee->full_name)) ?: [])
                ->filter()
                ->take(2)
                ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode('');
            $pendingRequestsCount = $requests
                ->where('status', \App\Enums\ProfileUpdateStatus::Pending)
                ->count();
            $accountUrl = \Filament\Facades\Filament::getProfileUrl();
            $sections = $this->getProfileSections();
            $currentSectionMeta = $sections[$activeSection] ?? $sections['personal'];
        @endphp

        <div class="space-y-6">
            {{-- Executive Identity Hero Card --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-white/10 dark:bg-[#202530]">
                <div class="flex flex-col justify-between gap-5 p-5 sm:flex-row sm:items-center sm:p-6">
                    <div class="flex items-start gap-4 sm:items-center">
                        @if ($photoUrl !== null)
                            <img
                                src="{{ $photoUrl }}"
                                alt="{{ $employee->full_name }}"
                                class="h-20 w-20 shrink-0 rounded-lg border border-slate-200 object-cover shadow-xs dark:border-white/15"
                            />
                        @else
                            <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg border border-primary-200 bg-primary-50 text-xl font-bold text-primary-700 dark:border-primary-500/30 dark:bg-primary-950/50 dark:text-primary-300">
                                {{ $initials !== '' ? $initials : 'HR' }}
                            </div>
                        @endif

                        <div class="min-w-0 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                                    {{ $employee->full_name }}
                                </h2>
                                <x-filament::badge color="primary">
                                    {{ $employment->staff_no }}
                                </x-filament::badge>
                                @if ($employment->branch)
                                    <x-filament::badge color="info">
                                        {{ $employment->branch->code }}
                                    </x-filament::badge>
                                @endif
                                <x-filament::badge :color="$employment->status->color()">
                                    {{ $employment->status->getLabel() }}
                                </x-filament::badge>
                            </div>

                            <p class="text-sm text-slate-600 dark:text-slate-300">
                                {{ collect([
                                    $employment->position?->localized_name,
                                    $employment->department?->localized_name,
                                    $employment->branch?->name,
                                ])->filter()->implode(' • ') }}
                            </p>
                        </div>
                    </div>

                    @if ($accountUrl)
                        <div class="shrink-0">
                            <x-filament::button
                                tag="a"
                                :href="$accountUrl"
                                color="gray"
                                size="sm"
                                icon="heroicon-o-lock-closed"
                            >
                                {{ __('hrppn.my_profile.account_security_btn') }}
                            </x-filament::button>
                        </div>
                    @endif
                </div>

                {{-- Two-Column Profile Summary --}}
                <div class="grid grid-cols-1 divide-y divide-slate-200 border-t border-slate-200 lg:grid-cols-2 lg:divide-x lg:divide-y-0 dark:divide-white/10 dark:border-white/10">
                    <div class="p-5 sm:p-6">
                        <h3 class="mb-4 text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                            {{ __('hrppn.my_profile.service_card_title') }}
                        </h3>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.my_profile.ic_no') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employee->ic_no ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.my_profile.joined_at') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employment->joined_at?->format('d/m/Y') ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.fields.employment_type') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employment->employmentType?->localized_name ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.fields.grade') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employment->grade?->code ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.fields.epf_no') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employee->epf_no ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.fields.socso_no') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employee->socso_no ?: '-' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="p-5 sm:p-6">
                        <h3 class="mb-4 text-xs font-semibold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                            {{ __('hrppn.my_profile.contact_card_title') }}
                        </h3>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.profile_update_request.fields.phone') }}</dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{{ $employee->phone ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.profile_update_request.fields.personal_email') }}</dt>
                                <dd class="mt-0.5 truncate font-medium text-slate-900 dark:text-slate-100">{{ $employee->personal_email ?: '-' }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ __('hrppn.resources.profile_update_request.fields.bank_name') }} / {{ __('hrppn.resources.profile_update_request.fields.bank_account_no') }}
                                </dt>
                                <dd class="mt-0.5 font-medium text-slate-900 dark:text-slate-100">
                                    {{ $employee->bank_name ?: '-' }}
                                    @if (filled($employee->bank_account_no))
                                        <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs text-slate-700 dark:bg-white/10 dark:text-slate-200">{{ $employee->bank_account_no }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 text-xs sm:grid-cols-2 dark:border-white/10">
                            <div>
                                <div class="font-semibold text-slate-700 dark:text-slate-200">{{ __('hrppn.relations.emergency_contacts.title') }}</div>
                                <ul class="mt-1 space-y-1 text-slate-600 dark:text-slate-400">
                                    @forelse ($employee->emergencyContacts as $ec)
                                        <li class="flex flex-wrap items-center gap-1">
                                            <span>{{ $ec->name }} ({{ $ec->relationship }}) — {{ $ec->phone }}</span>
                                            @if ($ec->is_primary)
                                                <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                                    {{ __('hrppn.my_profile.primary_badge') }}
                                                </span>
                                            @endif
                                        </li>
                                    @empty
                                        <li>-</li>
                                    @endforelse
                                </ul>
                            </div>
                            <div>
                                <div class="font-semibold text-slate-700 dark:text-slate-200">{{ __('hrppn.relations.children.title') }}</div>
                                <ul class="mt-1 space-y-1 text-slate-600 dark:text-slate-400">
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
                    </div>
                </div>
            </div>

            {{-- Update Request Banner --}}
            <div class="rounded-xl border border-blue-200/80 bg-blue-50/70 px-4 py-3 text-xs text-blue-900 dark:border-blue-500/30 dark:bg-blue-950/30 dark:text-blue-100">
                <div class="font-semibold">{{ __('hrppn.my_profile.form_heading') }}</div>
                <p class="mt-0.5 opacity-90">{{ __('hrppn.my_profile.form_helper') }}</p>
            </div>

            {{-- Detailed Multi-Section Profile Form Shell --}}
            <div
                x-data="{
                    activeSection: $wire.entangle('activeSection').live,
                }"
                class="hrppn-staff-shell flex flex-col gap-6 lg:flex-row lg:items-start"
            >
                <aside class="hrppn-staff-sidebar w-full shrink-0 lg:sticky lg:top-20 lg:w-64 xl:w-72">
                    <nav aria-label="My Profile Sections" class="flex flex-row gap-1 overflow-x-auto p-2 lg:flex-col lg:gap-0.5 lg:overflow-x-visible lg:px-0 lg:py-2">
                        @foreach ($sections as $key => $item)
                            <button
                                type="button"
                                x-on:click="activeSection = '{{ $key }}'"
                                wire:click="setActiveSection('{{ $key }}')"
                                :class="activeSection === '{{ $key }}' ? 'hrppn-staff-nav-item is-active' : 'hrppn-staff-nav-item'"
                                class="hrppn-staff-nav-item {{ $activeSection === $key ? 'is-active' : '' }}"
                            >
                                <x-filament::icon
                                    :icon="$item['icon']"
                                    class="hrppn-staff-nav-icon h-5 w-5 shrink-0"
                                />
                                <span class="whitespace-nowrap lg:whitespace-normal">{{ $item['label'] }}</span>
                            </button>
                        @endforeach
                    </nav>
                </aside>

                <div class="hrppn-staff-content-card min-w-0 flex-1">
                    <div class="mb-6 border-b border-slate-100 pb-4 dark:border-white/10">
                        <h2 class="text-lg font-semibold text-slate-800 dark:text-slate-100">
                            {{ $currentSectionMeta['heading'] }}
                        </h2>
                        @if (! empty($currentSectionMeta['description']))
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ $currentSectionMeta['description'] }}
                            </p>
                        @endif
                    </div>

                    @if ($errors->any())
                        <div class="mb-5 rounded-lg border border-danger-300 bg-danger-50 p-3.5 text-sm text-danger-800 dark:border-danger-500/40 dark:bg-danger-950/40 dark:text-danger-200">
                            <ul class="list-inside list-disc space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form wire:submit="submitRequest" class="hrppn-staff-form space-y-6">
                        {{ $this->form }}

                        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-white/10">
                            <x-filament::button type="submit" icon="heroicon-o-paper-airplane">
                                {{ __('hrppn.my_profile.submit_button') }}
                            </x-filament::button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- History Card --}}
            <x-filament::section :heading="__('hrppn.my_profile.history_heading')" icon="heroicon-o-clock" icon-color="gray" :compact="true">
                @if ($pendingRequestsCount > 0)
                    <x-slot name="afterHeader">
                        <x-filament::badge color="warning">{{ $pendingRequestsCount }}</x-filament::badge>
                    </x-slot>
                @endif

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
