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
        {{-- Left Corporate & System Information Panel (Compact) --}}
        <aside class="hrppn-login-info-panel order-2 flex flex-col justify-between gap-5 p-6 sm:p-7 lg:order-1 lg:col-span-6">
            <div class="space-y-4">
                {{-- Brand Identity Header --}}
                <div class="flex items-center gap-3.5">
                    <div class="hrppn-login-logo-box inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-md ring-2 ring-[#cc183c]/30">
                        <img
                            src="{{ asset('images/peladang-logo.png') }}"
                            alt="{{ __('hrppn.app.full_name') }}"
                            class="h-full w-full object-contain"
                        />
                    </div>

                    <div class="min-w-0 space-y-1">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-[#a8a86c]/40 bg-[#54a860]/20 px-2.5 py-0.5 text-[10px] font-semibold tracking-wider text-[#eef0d6] uppercase">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#7ee08c]"></span>
                            {{ __('hrppn.auth.portal_badge') }}
                        </span>

                        <h2 class="text-base leading-snug font-bold tracking-tight text-white">
                            {{ __('hrppn.auth.organization_name') }}
                        </h2>
                        <p class="text-[11.5px] leading-snug font-medium text-[#d7e6da]">
                            {{ __('hrppn.app.full_name') }}
                        </p>
                    </div>
                </div>

                {{-- System Overview --}}
                <div class="space-y-1.5 border-t border-white/15 pt-4">
                    <div class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wider text-[#e9e8b8] uppercase">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 text-[#7ee08c]">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                        </svg>
                        <span>{{ __('hrppn.auth.system_info.section_title') }}</span>
                    </div>

                    <p class="text-xs leading-relaxed text-white/85">
                        {{ __('hrppn.auth.system_info.summary') }}
                    </p>
                </div>

                {{-- Compact System Modules --}}
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div class="hrppn-login-feature-card flex items-center gap-2.5 rounded-lg p-2.5">
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-[#54a860]/25 text-[#8ae696] ring-1 ring-[#54a860]/35">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-4 w-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                            </svg>
                        </div>
                        <span class="text-[11.5px] leading-tight font-semibold text-white">
                            {{ __('hrppn.auth.system_info.features.organization.title') }}
                        </span>
                    </div>

                    <div class="hrppn-login-feature-card flex items-center gap-2.5 rounded-lg p-2.5">
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-[#a8a86c]/25 text-[#ecebb8] ring-1 ring-[#a8a86c]/35">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-4 w-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                        </div>
                        <span class="text-[11.5px] leading-tight font-semibold text-white">
                            {{ __('hrppn.auth.system_info.features.hr.title') }}
                        </span>
                    </div>

                    <div class="hrppn-login-feature-card flex items-center gap-2.5 rounded-lg p-2.5">
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-[#54a860]/25 text-[#8ae696] ring-1 ring-[#54a860]/35">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-4 w-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                        </div>
                        <span class="text-[11.5px] leading-tight font-semibold text-white">
                            {{ __('hrppn.auth.system_info.features.leave.title') }}
                        </span>
                    </div>

                    <div class="hrppn-login-feature-card flex items-center gap-2.5 rounded-lg p-2.5">
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-[#cc183c]/25 text-[#fda4af] ring-1 ring-[#cc183c]/40">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="h-4 w-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                            </svg>
                        </div>
                        <span class="text-[11.5px] leading-tight font-semibold text-white">
                            {{ __('hrppn.auth.system_info.features.payroll.title') }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Compact Bottom Metadata Strip --}}
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/15 pt-3 text-[11px]">
                <span class="font-medium text-white/80">
                    {{ __('hrppn.auth.system_info.meta.scope_value') }}
                </span>
                <span class="font-semibold text-[#9be7a6]">
                    {{ __('hrppn.auth.system_info.meta.security_value') }}
                </span>
            </div>
        </aside>

        {{-- Right Login Form Panel --}}
        <section class="hrppn-login-form-panel order-1 flex flex-col justify-center p-6 sm:p-7 lg:order-2 lg:col-span-6">
            {{-- Compact Brand Header on Mobile --}}
            <div class="mb-4 flex items-center gap-3 border-b border-slate-200/80 pb-3.5 lg:hidden dark:border-white/10">
                <img
                    src="{{ asset('images/peladang-logo.png') }}"
                    alt="{{ __('hrppn.app.full_name') }}"
                    class="h-10 w-10 shrink-0 rounded-lg bg-white p-1 object-contain"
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

            <div class="mb-5">
                <span class="inline-flex items-center gap-1.5 rounded-md border border-[#cc183c]/15 bg-[#cc183c]/8 px-2.5 py-0.5 text-[10.5px] font-semibold tracking-wide text-[#a81331] uppercase dark:border-[#cc183c]/30 dark:bg-[#cc183c]/15 dark:text-[#fda4af]">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3 w-3">
                        <path fill-rule="evenodd" d="M8 1a3.5 3.5 0 0 0-3.5 3.5V7A1.5 1.5 0 0 0 3 8.5v5A1.5 1.5 0 0 0 4.5 15h7a1.5 1.5 0 0 0 1.5-1.5v-5A1.5 1.5 0 0 0 11.5 7V4.5A3.5 3.5 0 0 0 8 1Zm2 6V4.5a2 2 0 1 0-4 0V7h4Z" clip-rule="evenodd" />
                    </svg>
                    {{ __('hrppn.auth.authorized_access') }}
                </span>

                @if (filled($heading))
                    <h1 class="mt-2.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl dark:text-white">
                        {{ $heading }}
                    </h1>
                @endif

                @if (filled($subheading))
                    <p class="mt-1 text-xs leading-relaxed text-slate-500 sm:text-sm dark:text-slate-400">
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
