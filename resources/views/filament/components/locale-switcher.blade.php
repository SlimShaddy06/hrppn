@php
    $currentLocale = app()->getLocale();
    $locales = config('hrppn.locales', ['ms' => 'Bahasa Melayu', 'en' => 'English']);
@endphp

<div class="flex items-center gap-1 rounded-lg border border-gray-200 bg-white/80 p-0.5 text-xs font-medium shadow-xs dark:border-gray-700 dark:bg-gray-900/80" title="{{ __('hrppn.locale.switch_to') }}">
    @foreach ($locales as $code => $label)
        <form method="POST" action="{{ route('locale.switch', $code) }}" class="inline">
            @csrf
            <button
                type="submit"
                @class([
                    'rounded-md px-2 py-1 transition-colors cursor-pointer',
                    'bg-primary-600 text-white shadow-xs' => $currentLocale === $code,
                    'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' => $currentLocale !== $code,
                ])
                title="{{ $label }}"
            >
                {{ __('hrppn.locale.' . $code) }}
            </button>
        </form>
    @endforeach
</div>
