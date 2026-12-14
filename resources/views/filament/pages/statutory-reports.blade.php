<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section :heading="__('hrppn.statutory_reports.monthly_heading')" :description="__('hrppn.statutory_reports.monthly_desc')">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                        {{ __('hrppn.statutory_reports.select_run') }}
                    </label>
                    <select wire:model.live="selectedRunId" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900">
                        @foreach ($runs as $run)
                            <option value="{{ $run->id }}">{{ $run->period_label }} ({{ $run->status->getLabel() }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($selectedRun)
                <div class="mt-4 flex flex-wrap gap-2">
                    <x-filament::button tag="a" :href="route('payroll.run.epf-ecaruman', $selectedRun)" color="primary" icon="heroicon-o-arrow-down-tray">
                        {{ __('hrppn.statutory_reports.epf_ecaruman') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.perkeso-assist', $selectedRun)" color="info" icon="heroicon-o-arrow-down-tray">
                        {{ __('hrppn.statutory_reports.perkeso_assist') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.lhdn-cp39', $selectedRun)" color="warning" icon="heroicon-o-arrow-down-tray">
                        {{ __('hrppn.statutory_reports.lhdn_cp39') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.payment-list-excel', $selectedRun)" color="success" icon="heroicon-o-table-cells">
                        {{ __('hrppn.statutory_reports.payment_list_excel') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.payment-list-pdf', $selectedRun)" target="_blank" color="gray" icon="heroicon-o-document-text">
                        {{ __('hrppn.statutory_reports.payment_list_pdf') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.payslips-pdf', ['payrollRun' => $selectedRun, 'paper' => 'a4'])" target="_blank" color="gray" icon="heroicon-o-document-duplicate">
                        {{ __('hrppn.statutory_reports.bulk_payslips_pdf') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.run.payslips-zip', ['payrollRun' => $selectedRun, 'paper' => 'a4'])" color="gray" icon="heroicon-o-archive-box-arrow-down">
                        {{ __('hrppn.statutory_reports.bulk_payslips_zip') }}
                    </x-filament::button>
                </div>
            @else
                <p class="mt-3 text-sm text-gray-500">{{ __('hrppn.statutory_reports.no_runs') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('hrppn.statutory_reports.annual_heading')" :description="__('hrppn.statutory_reports.annual_desc')">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                        {{ __('hrppn.statutory_reports.select_year') }}
                    </label>
                    <select wire:model.live="selectedYear" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900">
                        @foreach ($years as $year)
                            <option value="{{ $year }}">{{ $year }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">
                        {{ __('hrppn.statutory_reports.select_employee') }}
                    </label>
                    <select wire:model.live="selectedEmploymentId" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900">
                        @foreach ($employments as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->staff_no }} — {{ $emp->employee->full_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <x-filament::button wire:click="downloadBorangE" color="primary" icon="heroicon-o-document-text">
                    {{ __('hrppn.statutory_reports.borang_e_pdf') }}
                </x-filament::button>
                <x-filament::button wire:click="downloadCp8d" color="info" icon="heroicon-o-table-cells">
                    {{ __('hrppn.statutory_reports.lhdn_cp8d') }}
                </x-filament::button>
                <x-filament::button wire:click="downloadCp22(false)" color="gray" icon="heroicon-o-user-plus">
                    {{ __('hrppn.statutory_reports.lhdn_cp22') }}
                </x-filament::button>
                <x-filament::button wire:click="downloadCp22(true)" color="gray" icon="heroicon-o-user-minus">
                    {{ __('hrppn.statutory_reports.lhdn_cp22a') }}
                </x-filament::button>

                @if ($selectedEmploymentId)
                    <x-filament::button tag="a" :href="route('payroll.employment.borang-ea', ['employment' => $selectedEmploymentId, 'year' => $selectedYear])" target="_blank" color="success" icon="heroicon-o-document-check">
                        {{ __('hrppn.statutory_reports.borang_ea_pdf') }}
                    </x-filament::button>
                    <x-filament::button tag="a" :href="route('payroll.employment.salary-confirmation', ['employment' => $selectedEmploymentId])" target="_blank" color="warning" icon="heroicon-o-document-arrow-down">
                        {{ __('hrppn.statutory_reports.salary_confirmation_pdf') }}
                    </x-filament::button>
                @endif
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
