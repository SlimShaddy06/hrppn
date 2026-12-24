@php
    /** @var \App\Models\AttendanceLog $record */
    $record = $getRecord();
    $hasNote = $record->note_category !== null || filled($record->destination) || filled($record->notes);
    $accentClass = match ($record->note_category?->getColor()) {
        'warning' => 'border-l-amber-400 dark:border-l-amber-500',
        'danger' => 'border-l-rose-400 dark:border-l-rose-500',
        'success' => 'border-l-emerald-400 dark:border-l-emerald-500',
        'info' => 'border-l-sky-400 dark:border-l-sky-500',
        'primary' => 'border-l-primary-400 dark:border-l-primary-500',
        default => 'border-l-gray-300 dark:border-l-gray-600',
    };
@endphp

@if ($hasNote)
    <div class="max-w-[260px] space-y-1 rounded-md border border-gray-200/80 border-l-2 bg-gray-50/70 px-2.5 py-1.5 text-[11px] leading-relaxed dark:border-white/10 dark:bg-white/5 {{ $accentClass }}">
        @if ($record->note_category !== null || filled($record->destination))
            <div class="flex flex-wrap items-center gap-1.5">
                @if ($record->note_category !== null)
                    <x-filament::badge :color="$record->note_category->getColor()" size="sm">
                        {{ $record->note_category->getLabel() }}
                    </x-filament::badge>
                @endif
                @if (filled($record->destination))
                    <span class="inline-flex items-center gap-1 font-medium text-gray-800 break-words dark:text-gray-100">
                        <x-filament::icon icon="heroicon-m-map-pin" class="h-3 w-3 shrink-0 text-gray-400" />
                        <span>{{ $record->destination }}</span>
                    </span>
                @endif
            </div>
        @endif

        @if (filled($record->notes))
            <p class="whitespace-pre-line break-words text-gray-600 dark:text-gray-300">{{ trim((string) $record->notes) }}</p>
        @endif
    </div>
@else
    <span class="text-xs text-gray-400">-</span>
@endif
