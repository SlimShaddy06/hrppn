@php
    use Filament\Support\Facades\FilamentView;
    use Filament\Tables\Contracts\HasTable;
    use Filament\View\PanelsRenderHook;

    $heading = $this->getHeading();
    $subheading = $this->getSubheading();
    $renderHookScopes = $this->getRenderHookScopes();
@endphp

<div class="fi-simple-page hrppn-login-page">
    {{ FilamentView::renderHook(PanelsRenderHook::SIMPLE_PAGE_START, scopes: $renderHookScopes) }}

    <div class="hrppn-login-split grid grid-cols-1 lg:grid-cols-12">
        {{-- Left Corporate & System Information Panel --}}
        <aside class="hrppn-login-info-panel order-2 flex flex-col justify-between gap-7 p-6 sm:p-8 lg:order-1 lg:col-span-7 lg:p-10">
            <div class="space-y-6">
                {{-- Brand Identity Header --}}
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <div class="hrppn-login-logo-box inline-flex h-18 w-18 shrink-0 items-center justify-center rounded-2xl bg-white p-2 shadow-lg ring-2 ring-[#cc183c]/30">
                        <img
                            src="{{ asset('images/peladang-logo.png') }}"
                            alt="{{ __('hrppn.app.full_name') }}"
                            class="h-full w-full object-contain"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <span class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/95 px-3 py-0.5 text-[11px] font-bold tracking-wider text-[#144b2b] uppercase shadow-xs dark:border-[#a8a86c]/40 dark:bg-[#54a860]/20 dark:text-[#eef0d6]">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#cc183c] dark:bg-[#6ee07f]"></span>
                            {{ __('hrppn.auth.portal_badge') }}
                        </span>

                        <h2 class="text-lg font-bold tracking-tight text-white sm:text-xl">
                            {{ __('hrppn.auth.organization_name') }}
                        </h2>
                        <p class="text-xs font-medium text-white/85">
                            {{ __('hrppn.app.full_name') }}
                        </p>
                    </div>
                </div>

                {{-- System Overview --}}
                <div class="space-y-2 border-t border-white/15 pt-5">
                    <div class="flex items-center gap-2 text-xs font-semibold tracking-wider text-white/95 uppercase">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-[#f0eeb8]">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                        </svg>
                        <span>{{ __('hrppn.auth.system_info.section_title') }}</span>
                    </div>

                    <p class="text-sm leading-relaxed text-white/90">
                        {{ __('hrppn.auth.system_info.summary') }}
                    </p>
                </div>

                {{-- Key System Modules (Crisp White Corporate Cards in Light Mode) --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="hrppn-login-feature-card rounded-xl p-3.5">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#54a860]/15 text-[#1f6f37] ring-1 ring-[#54a860]/25 dark:bg-[#54a860]/22 dark:text-[#7ee08c] dark:ring-[#54a860]/35">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-5 w-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-[#0f291c] dark:text-white">
                                    {{ __('hrppn.auth.system_info.features.organization.title') }}
                                </h3>
                                <p class="mt-1 text-[11.5px] leading-relaxed text-slate-600 dark:text-[#cedbd1]/90">
                                    {{ __('hrppn.auth.system_info.features.organization.desc') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="hrppn-login-feature-card rounded-xl p-3.5">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#a8a86c]/20 text-[#6c6b30] ring-1 ring-[#a8a86c]/35 dark:bg-[#a8a86c]/22 dark:text-[#e0dfab] dark:ring-[#a8a86c]/35">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-5 w-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-[#0f291c] dark:text-white">
                                    {{ __('hrppn.auth.system_info.features.hr.title') }}
                                </h3>
                                <p class="mt-1 text-[11.5px] leading-relaxed text-slate-600 dark:text-[#cedbd1]/90">
                                    {{ __('hrppn.auth.system_info.features.hr.desc') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="hrppn-login-feature-card rounded-xl p-3.5">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#54a860]/15 text-[#1f6f37] ring-1 ring-[#54a860]/25 dark:bg-[#54a860]/22 dark:text-[#8ae696] dark:ring-[#54a860]/35">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-5 w-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-[#0f291c] dark:text-white">
                                    {{ __('hrppn.auth.system_info.features.leave.title') }}
                                </h3>
                                <p class="mt-1 text-[11.5px] leading-relaxed text-slate-600 dark:text-[#cedbd1]/90">
                                    {{ __('hrppn.auth.system_info.features.leave.desc') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="hrppn-login-feature-card rounded-xl p-3.5">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#cc183c]/12 text-[#b81434] ring-1 ring-[#cc183c]/25 dark:bg-[#cc183c]/22 dark:text-[#fda4af] dark:ring-[#cc183c]/35">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-5 w-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-[#0f291c] dark:text-white">
                                    {{ __('hrppn.auth.system_info.features.payroll.title') }}
                                </h3>
                                <p class="mt-1 text-[11.5px] leading-relaxed text-slate-600 dark:text-[#cedbd1]/90">
                                    {{ __('hrppn.auth.system_info.features.payroll.desc') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bottom Metadata Strip --}}
            <div class="grid grid-cols-1 gap-3 border-t border-white/15 pt-4 sm:grid-cols-3">
                <div>
                    <p class="text-[10px] font-semibold tracking-wider text-white/70 uppercase">
                        {{ __('hrppn.auth.system_info.meta.scope_label') }}
                    </p>
                    <p class="mt-0.5 text-xs font-semibold text-white">
                        {{ __('hrppn.auth.system_info.meta.scope_value') }}
                    </p>
                </div>

                <div>
                    <p class="text-[10px] font-semibold tracking-wider text-white/70 uppercase">
                        {{ __('hrppn.auth.system_info.meta.access_label') }}
                    </p>
                    <p class="mt-0.5 text-xs font-semibold text-white">
                        {{ __('hrppn.auth.system_info.meta.access_value') }}
                    </p>
                </div>

                <div>
                    <p class="text-[10px] font-semibold tracking-wider text-white/70 uppercase">
                        {{ __('hrppn.auth.system_info.meta.security_label') }}
                    </p>
                    <p class="mt-0.5 text-xs font-semibold text-[#d9f5dd]">
                        {{ __('hrppn.auth.system_info.meta.security_value') }}
                    </p>
                </div>
            </div>
        </aside>

        {{-- Right Login Form Panel --}}
        <section class="hrppn-login-form-panel order-1 flex flex-col justify-center p-6 sm:p-8 lg:order-2 lg:col-span-5 lg:p-10">
            {{-- Compact Brand Header on Mobile --}}
            <div class="mb-5 flex items-center gap-3 border-b border-slate-200/80 pb-4 lg:hidden dark:border-white/10">
                <img
                    src="{{ asset('images/peladang-logo.png') }}"
                    alt="{{ __('hrppn.app.full_name') }}"
                    class="h-11 w-11 shrink-0 object-contain"
                />
                <div class="min-w-0">
                    <p class="truncate text-xs font-bold text-slate-900 dark:text-white">
                        {{ __('hrppn.auth.organization_name') }}
                    </p>
                    <p class="truncate text-[11px] font-medium text-[#1f6f37] dark:text-[#7ee08c]">
                        {{ __('hrppn.auth.portal_badge') }}
                    </p>
                </div>
            </div>

            <div class="mb-6">
                <span class="inline-flex items-center gap-1.5 rounded-md border border-[#cc183c]/15 bg-[#cc183c]/8 px-2.5 py-1 text-[11px] font-semibold tracking-wide text-[#a81331] uppercase dark:border-[#cc183c]/30 dark:bg-[#cc183c]/15 dark:text-[#fda4af]">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5">
                        <path fill-rule="evenodd" d="M8 1a3.5 3.5 0 0 0-3.5 3.5V7A1.5 1.5 0 0 0 3 8.5v5A1.5 1.5 0 0 0 4.5 15h7a1.5 1.5 0 0 0 1.5-1.5v-5A1.5 1.5 0 0 0 11.5 7V4.5A3.5 3.5 0 0 0 8 1Zm2 6V4.5a2 2 0 1 0-4 0V7h4Z" clip-rule="evenodd" />
                    </svg>
                    {{ __('hrppn.auth.authorized_access') }}
                </span>

                @if (filled($heading))
                    <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                        {{ $heading }}
                    </h1>
                @endif

                @if (filled($subheading))
                    <p class="mt-1.5 text-sm leading-relaxed text-slate-500 dark:text-slate-400">
                        {{ $subheading }}
                    </p>
                @endif
            </div>

            <div class="hrppn-login-form-body">
                {{ $this->content }}
            </div>
        </section>
    </div>

    @if (! $this instanceof HasTable)
        <x-filament-actions::modals />
    @endif

    {{ FilamentView::renderHook(PanelsRenderHook::SIMPLE_PAGE_END, scopes: $renderHookScopes) }}
</div>
