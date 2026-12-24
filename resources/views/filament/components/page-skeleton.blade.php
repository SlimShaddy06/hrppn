<div
    id="hrppn-page-skeleton"
    aria-hidden="true"
    class="hrppn-page-skeleton"
>
    <div class="space-y-6">
        {{-- Header & Action Skeleton --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-2">
                <div class="hrppn-skel-bar h-7 w-56 rounded-lg sm:w-72"></div>
                <div class="hrppn-skel-bar h-4 w-40 rounded-md sm:w-52"></div>
            </div>
            <div class="flex items-center gap-2.5">
                <div class="hrppn-skel-bar h-9 w-28 rounded-lg"></div>
                <div class="hrppn-skel-bar h-9 w-36 rounded-lg"></div>
            </div>
        </div>

        {{-- Summary Stat Cards Skeleton --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @for ($i = 0; $i < 4; $i++)
                <div class="rounded-lg border border-[#dfe4f1] bg-white p-4 dark:border-white/10 dark:bg-[#202530]">
                    <div class="flex items-center justify-between">
                        <div class="hrppn-skel-bar h-3.5 w-24 rounded"></div>
                        <div class="hrppn-skel-bar h-7 w-7 rounded-md"></div>
                    </div>
                    <div class="hrppn-skel-bar mt-3 h-7 w-20 rounded-md"></div>
                    <div class="hrppn-skel-bar mt-2.5 h-3 w-32 rounded"></div>
                </div>
            @endfor
        </div>

        {{-- Main Table / Content Card Skeleton --}}
        <div class="overflow-hidden rounded-lg border border-[#dfe4f1] bg-white dark:border-white/10 dark:bg-[#202530]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#dfe4f1] bg-[#f8f9fc] px-5 py-3.5 dark:border-white/10 dark:bg-[#242933]">
                <div class="hrppn-skel-bar h-4 w-40 rounded"></div>
                <div class="flex items-center gap-2">
                    <div class="hrppn-skel-bar h-8 w-44 rounded-lg"></div>
                    <div class="hrppn-skel-bar h-8 w-20 rounded-lg"></div>
                </div>
            </div>

            <div class="divide-y divide-[#dfe4f1] px-5 py-3 dark:divide-white/10">
                @for ($row = 0; $row < 7; $row++)
                    <div class="flex items-center justify-between gap-4 py-3.5">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <div class="hrppn-skel-bar h-9 w-9 shrink-0 rounded-lg"></div>
                            <div class="min-w-0 flex-1 space-y-2">
                                <div class="hrppn-skel-bar h-3.5 w-2/5 rounded"></div>
                                <div class="hrppn-skel-bar h-3 w-1/4 rounded"></div>
                            </div>
                        </div>
                        <div class="hidden items-center gap-6 sm:flex">
                            <div class="hrppn-skel-bar h-3.5 w-24 rounded"></div>
                            <div class="hrppn-skel-bar h-6 w-20 rounded-full"></div>
                            <div class="hrppn-skel-bar h-7 w-16 rounded-md"></div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>
    </div>
</div>
