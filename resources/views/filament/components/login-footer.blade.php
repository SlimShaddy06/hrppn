<div class="mt-6 border-t border-slate-200/80 pt-4 text-center dark:border-white/10">
    <p class="inline-flex items-center justify-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400">
            <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
        </svg>
        <span>{{ __('hrppn.auth.security_footer') }}</span>
    </p>
    <p class="mt-1.5 text-[11px] text-slate-400 dark:text-slate-500">
        {{ __('hrppn.auth.copyright', ['year' => now()->year]) }}
    </p>
</div>
