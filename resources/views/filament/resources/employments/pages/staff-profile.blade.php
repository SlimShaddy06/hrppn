@php
    $sections = $this->getStaffSections();
    $currentSectionMeta = $sections[$activeSection] ?? $sections['personal'];
    $formSections = $this->getFormSectionKeys();
    $record = $this->getRecord();
    $isEditMode = $this instanceof \App\Filament\Resources\Employments\Pages\EditEmployment;
    $accountStatus = $this->resolveStaffAccountStatus($record instanceof \App\Models\Employment ? $record : null);
@endphp

<x-filament-panels::page>
    <div
        x-data="{
            activeSection: $wire.entangle('activeSection').live,
            formSections: @js($formSections),
        }"
        class="hrppn-staff-shell flex flex-col gap-6 lg:flex-row lg:items-start"
    >
        {{-- Left Vertical Menu Card --}}
        <aside class="hrppn-staff-sidebar w-full shrink-0 lg:sticky lg:top-20 lg:w-64 xl:w-72">
            <div class="border-b border-slate-100 px-4 py-3 dark:border-white/10">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                    {{ __('hrppn.resources.employment.login_account.account_type_label') }}
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    <x-filament::badge :color="$accountStatus['color']">
                        {{ $accountStatus['badge_label'] }}
                    </x-filament::badge>
                    @if ($accountStatus['has_user'])
                        <x-filament::badge :color="$accountStatus['is_active'] ? 'success' : 'danger'">
                            {{ $accountStatus['is_active']
                                ? __('hrppn.resources.employment.login_account.status_linked')
                                : __('hrppn.resources.employment.login_account.status_disabled') }}
                        </x-filament::badge>
                    @endif
                </div>
            </div>

            <nav aria-label="Staff Profile Navigation" class="flex flex-row gap-1 overflow-x-auto p-2 lg:flex-col lg:gap-0.5 lg:overflow-x-visible lg:px-0 lg:py-2">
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

        {{-- Right Detail Card --}}
        <div class="hrppn-staff-content-card min-w-0 flex-1">
            <div class="mb-6 flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4 dark:border-white/10">
                <div>
                    <h2 class="text-lg font-semibold text-slate-800 dark:text-slate-100">
                        {{ $currentSectionMeta['heading'] }}
                    </h2>
                    @if (! empty($currentSectionMeta['description']))
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ $currentSectionMeta['description'] }}
                        </p>
                    @endif
                </div>

                @if ($activeSection === 'app_setting' && $this->canManageStaffLogin())
                    <x-filament::button
                        type="button"
                        size="sm"
                        color="primary"
                        icon="heroicon-o-key"
                        wire:click="mountAction('manageStaffLogin')"
                    >
                        {{ $record->employee->user_id !== null
                            ? __('hrppn.resources.employment.login_account.manage_button')
                            : __('hrppn.resources.employment.login_account.setup_button') }}
                    </x-filament::button>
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

            {{-- Form Panel (for sections with form fields) --}}
            <div x-show="formSections.includes(activeSection)" x-cloak>
                @if ($isEditMode)
                    <form wire:submit="save" id="form" class="hrppn-staff-form space-y-6">
                        {{ $this->form }}

                        <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-5 dark:border-white/10">
                            @foreach ($this->getFormActions() as $action)
                                {{ $action }}
                            @endforeach
                        </div>
                    </form>
                @else
                    <div class="hrppn-staff-form hrppn-staff-form-readonly">
                        {{ $this->form }}
                    </div>
                @endif
            </div>

            {{-- Contextual Relation Managers & Policy Summary Tables --}}
            @if ($activeSection === 'contact')
                @php $ecManager = \App\Filament\Resources\Employments\RelationManagers\EmergencyContactsRelationManager::class; @endphp
                @if ($ecManager::canViewForRecord($record, static::class))
                    <div class="mt-8 border-t border-slate-100 pt-6 dark:border-white/10">
                        @livewire($ecManager, ['ownerRecord' => $record, 'pageClass' => static::class], key('contact-ec-' . $record->getKey()))
                    </div>
                @endif
            @elseif ($activeSection === 'family_detail')
                <div class="space-y-8">
                    @foreach ([
                        \App\Filament\Resources\Employments\RelationManagers\SpousesRelationManager::class,
                        \App\Filament\Resources\Employments\RelationManagers\ChildrenRelationManager::class,
                    ] as $managerClass)
                        @if ($managerClass::canViewForRecord($record, static::class))
                            <div>
                                @livewire($managerClass, ['ownerRecord' => $record, 'pageClass' => static::class], key('family-' . $managerClass . '-' . $record->getKey()))
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($activeSection === 'compensation')
                <div class="mt-8 space-y-8 border-t border-slate-100 pt-6 dark:border-white/10">
                    @foreach ([
                        \App\Filament\Resources\Employments\RelationManagers\AllowancesRelationManager::class,
                        \App\Filament\Resources\Employments\RelationManagers\DeductionsRelationManager::class,
                        \App\Filament\Resources\Employments\RelationManagers\SalaryHistoriesRelationManager::class,
                    ] as $managerClass)
                        @if ($managerClass::canViewForRecord($record, static::class))
                            <div>
                                @livewire($managerClass, ['ownerRecord' => $record, 'pageClass' => static::class], key('comp-' . $managerClass . '-' . $record->getKey()))
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($activeSection === 'documents')
                @php $docManager = \App\Filament\Resources\Employments\RelationManagers\DocumentsRelationManager::class; @endphp
                @if ($docManager::canViewForRecord($record, static::class))
                    <div>
                        @livewire($docManager, ['ownerRecord' => $record, 'pageClass' => static::class], key('docs-' . $record->getKey()))
                    </div>
                @endif
            @elseif ($activeSection === 'career_progress')
                <div class="space-y-8">
                    @foreach ([
                        \App\Filament\Resources\Employments\RelationManagers\ServiceEventsRelationManager::class,
                        \App\Filament\Resources\Employments\RelationManagers\ExperiencesRelationManager::class,
                    ] as $managerClass)
                        @if ($managerClass::canViewForRecord($record, static::class))
                            <div>
                                @livewire($managerClass, ['ownerRecord' => $record, 'pageClass' => static::class], key('career-' . $managerClass . '-' . $record->getKey()))
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($activeSection === 'training_certificate')
                <div class="space-y-8">
                    @foreach ([
                        \App\Filament\Resources\Employments\RelationManagers\TrainingsRelationManager::class,
                        \App\Filament\Resources\Employments\RelationManagers\EducationsRelationManager::class,
                    ] as $managerClass)
                        @if ($managerClass::canViewForRecord($record, static::class))
                            <div>
                                @livewire($managerClass, ['ownerRecord' => $record, 'pageClass' => static::class], key('training-' . $managerClass . '-' . $record->getKey()))
                            </div>
                        @endif
                    @endforeach
                </div>
            @elseif ($activeSection === 'equipment')
                @php $equipManager = \App\Filament\Resources\Employments\RelationManagers\EquipmentsRelationManager::class; @endphp
                @if ($equipManager::canViewForRecord($record, static::class))
                    <div>
                        @livewire($equipManager, ['ownerRecord' => $record, 'pageClass' => static::class], key('equip-' . $record->getKey()))
                    </div>
                @endif
            @elseif ($activeSection === 'leave_policy')
                @php
                    $leavePolicies = $this->getApplicableLeavePolicies();
                    $leaveEntitlements = $this->getCurrentYearLeaveEntitlements();
                @endphp
                <div class="mt-8 space-y-6 border-t border-slate-100 pt-6 dark:border-white/10">
                    <div>
                        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
                            {{ __('hrppn.resources.employment.policies.current_year_entitlements', ['year' => now()->year]) }}
                        </h3>
                        @if ($leaveEntitlements->isEmpty())
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.policies.no_entitlements') }}</p>
                        @else
                            <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-white/10">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-600 dark:bg-white/5 dark:text-slate-300">
                                        <tr>
                                            <th class="px-3 py-2">{{ __('hrppn.resources.employment.policies.leave_type') }}</th>
                                            <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.entitled_days') }}</th>
                                            <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.carried_forward') }}</th>
                                            <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.used_days') }}</th>
                                            <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.remaining_days') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                                        @foreach ($leaveEntitlements as $entitlement)
                                            <tr>
                                                <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-200">
                                                    {{ $entitlement->leaveType?->localized_name ?? '-' }}
                                                </td>
                                                <td class="px-3 py-2 text-right">{{ number_format((float) $entitlement->entitled_days, 1) }}</td>
                                                <td class="px-3 py-2 text-right">{{ number_format((float) $entitlement->carried_forward_days, 1) }}</td>
                                                <td class="px-3 py-2 text-right">{{ number_format((float) $entitlement->used_days, 1) }}</td>
                                                <td class="px-3 py-2 text-right font-semibold text-primary-600 dark:text-primary-400">
                                                    {{ number_format((float) $entitlement->available_days, 1) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div>
                        <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
                            {{ __('hrppn.resources.employment.policies.applicable_leave_policies') }}
                        </h3>
                        @if ($leavePolicies->isEmpty())
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.policies.no_leave_policies') }}</p>
                        @else
                            <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-white/10">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-600 dark:bg-white/5 dark:text-slate-300">
                                        <tr>
                                            <th class="px-3 py-2">{{ __('hrppn.resources.employment.policies.leave_type') }}</th>
                                            <th class="px-3 py-2">{{ __('hrppn.resources.employment.policies.service_years') }}</th>
                                            <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.annual_days') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                                        @foreach ($leavePolicies as $policy)
                                            <tr>
                                                <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-200">
                                                    {{ $policy->leaveType?->localized_name ?? '-' }}
                                                </td>
                                                <td class="px-3 py-2 text-slate-600 dark:text-slate-300">
                                                    {{ $policy->min_service_years }} – {{ $policy->max_service_years ?? '∞' }}
                                                </td>
                                                <td class="px-3 py-2 text-right font-semibold">{{ number_format((float) $policy->annual_days, 1) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @elseif ($activeSection === 'claim_policy')
                @php $claimTypes = $this->getActiveClaimTypes(); @endphp
                <div class="mt-8 border-t border-slate-100 pt-6 dark:border-white/10">
                    <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
                        {{ __('hrppn.resources.employment.policies.active_claim_types') }}
                    </h3>
                    @if ($claimTypes->isEmpty())
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('hrppn.resources.employment.policies.no_claim_types') }}</p>
                    @else
                        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-white/10">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-600 dark:bg-white/5 dark:text-slate-300">
                                    <tr>
                                        <th class="px-3 py-2">{{ __('hrppn.resources.employment.policies.claim_type_name') }}</th>
                                        <th class="px-3 py-2 text-right">{{ __('hrppn.resources.employment.policies.claim_annual_limit') }}</th>
                                        <th class="px-3 py-2 text-center">{{ __('hrppn.resources.employment.policies.claim_receipt_required') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                                    @foreach ($claimTypes as $claimType)
                                        <tr>
                                            <td class="px-3 py-2 font-medium text-slate-800 dark:text-slate-200">
                                                {{ $claimType->localized_name }}
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                {{ $claimType->annual_limit_sen > 0 ? \App\Support\MoneyHelper::formatCents((int) $claimType->annual_limit_sen) : '-' }}
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                {{ $claimType->requires_receipt ? __('hrppn.common.yes') : __('hrppn.common.no') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @elseif ($activeSection === 'disciplinary')
                @php $discManager = \App\Filament\Resources\Employments\RelationManagers\DisciplinaryRecordsRelationManager::class; @endphp
                @if ($discManager::canViewForRecord($record, static::class))
                    <div>
                        @livewire($discManager, ['ownerRecord' => $record, 'pageClass' => static::class], key('disc-' . $record->getKey()))
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-filament-panels::page>
