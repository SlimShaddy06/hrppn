<div>
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="fi-header-heading text-2xl font-bold tracking-tight text-[#343a40] dark:text-white">
            {{ $heading }}
        </h1>
        <div class="flex items-center gap-2">
            @foreach ($actions as $action)
                {{ $action }}
            @endforeach
        </div>
    </div>

    @include('filament.resources.my-leaves.partials.balance-cards', [
        'entitlements' => $entitlements,
        'year' => $year ?? (int) now()->year,
    ])
</div>
