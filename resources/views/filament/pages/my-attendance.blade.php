<x-filament-panels::page>
    <div
        class="space-y-6"
        x-data="{
            locating: false,
            geoError: null,
            async resolvePlaceName(lat, lng) {
                try {
                    const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&zoom=18&addressdetails=1&accept-language=ms,en`, {
                        signal: AbortSignal.timeout(2200),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        const addr = data?.address || {};
                        const raw = [data?.name, addr.building, addr.amenity, addr.office, addr.road, addr.neighbourhood, addr.suburb, addr.village, addr.town, addr.city, addr.state];
                        const parts = [];
                        const seen = new Set();
                        for (const item of raw) {
                            if (typeof item !== 'string') continue;
                            const clean = item.trim();
                            if (!clean) continue;
                            const key = clean.toLowerCase();
                            if (seen.has(key)) continue;
                            seen.add(key);
                            parts.push(clean);
                            if (parts.length >= 4) break;
                        }
                        if (parts.length > 0) return parts.join(', ');
                        if (typeof data?.display_name === 'string' && data.display_name.trim()) return data.display_name.trim().slice(0, 250);
                    }
                } catch (_) {}
                try {
                    const res = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${encodeURIComponent(lat)}&longitude=${encodeURIComponent(lng)}&localityLanguage=ms`, {
                        signal: AbortSignal.timeout(2200),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        const parts = [data?.locality, data?.city, data?.principalSubdivision].filter((v) => typeof v === 'string' && v.trim() !== '');
                        const unique = [...new Set(parts.map((v) => v.trim()))];
                        if (unique.length > 0) return unique.slice(0, 4).join(', ');
                    }
                } catch (_) {}
                return null;
            },
            captureLocation(action) {
                if (! navigator.geolocation) {
                    $wire[action]();
                    return;
                }
                this.locating = true;
                this.geoError = null;
                navigator.geolocation.getCurrentPosition(
                    async (pos) => {
                        const lat = pos.coords.latitude;
                        const lng = pos.coords.longitude;
                        $wire.set('latitude', lat);
                        $wire.set('longitude', lng);
                        const placeName = await this.resolvePlaceName(lat, lng);
                        $wire.set('locationName', placeName);
                        this.locating = false;
                        $wire[action]();
                    },
                    () => {
                        $wire.set('locationName', null);
                        this.locating = false;
                        $wire[action]();
                    },
                    { enableHighAccuracy: true, timeout: 6000 }
                );
            }
        }"
    >
        <x-filament::section :heading="__('hrppn.my_attendance.today_heading')">
            <div class="flex flex-wrap items-center justify-between gap-4">
                @php
                    $geocoder = app(\App\Services\Attendance\ReverseGeocoderService::class);
                    $todayInLocation = $todayLog ? $geocoder->resolveForLog($todayLog, 'in') : null;
                    $todayOutLocation = $todayLog ? $geocoder->resolveForLog($todayLog, 'out') : null;
                @endphp
                <div class="space-y-1 text-sm">
                    <div>
                        <span class="text-gray-500">{{ __('hrppn.resources.attendance_log.fields.clock_in') }}:</span>
                        <strong>{{ $todayLog?->clock_in_at?->timezone('Asia/Kuala_Lumpur')->format('H:i:s') ?? '-' }}</strong>
                        @if ($todayInLocation)
                            <span class="text-xs text-gray-500 dark:text-gray-400">— {{ $todayInLocation }}</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-gray-500">{{ __('hrppn.resources.attendance_log.fields.clock_out') }}:</span>
                        <strong>{{ $todayLog?->clock_out_at?->timezone('Asia/Kuala_Lumpur')->format('H:i:s') ?? '-' }}</strong>
                        @if ($todayOutLocation)
                            <span class="text-xs text-gray-500 dark:text-gray-400">— {{ $todayOutLocation }}</span>
                        @endif
                    </div>
                </div>

                <div class="flex gap-2">
                    <x-filament::button
                        color="success"
                        icon="heroicon-o-arrow-right-end-on-rectangle"
                        x-on:click="captureLocation('clockIn')"
                        x-bind:disabled="locating"
                    >
                        {{ __('hrppn.my_attendance.clock_in_btn') }}
                    </x-filament::button>
                    <x-filament::button
                        color="warning"
                        icon="heroicon-o-arrow-left-start-on-rectangle"
                        x-on:click="captureLocation('clockOut')"
                        x-bind:disabled="locating"
                    >
                        {{ __('hrppn.my_attendance.clock_out_btn') }}
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('hrppn.my_attendance.history_heading')">
            @if ($recentLogs->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('hrppn.my_attendance.no_records') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.work_date') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.clock_in') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.clock_in_location') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.clock_out') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.clock_out_location') }}</th>
                                <th class="py-2 pr-4">{{ __('hrppn.resources.attendance_log.fields.status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($recentLogs as $log)
                                <tr>
                                    <td class="py-2 pr-4 font-semibold">{{ $log->work_date->format('d/m/Y') }}</td>
                                    <td class="py-2 pr-4">{{ $log->clock_in_at?->timezone('Asia/Kuala_Lumpur')->format('H:i') ?? '-' }}</td>
                                    <td class="py-2 pr-4 text-xs text-gray-600 dark:text-gray-300">{{ $geocoder->resolveForLog($log, 'in') ?? '-' }}</td>
                                    <td class="py-2 pr-4">{{ $log->clock_out_at?->timezone('Asia/Kuala_Lumpur')->format('H:i') ?? '-' }}</td>
                                    <td class="py-2 pr-4 text-xs text-gray-600 dark:text-gray-300">{{ $geocoder->resolveForLog($log, 'out') ?? '-' }}</td>
                                    <td class="py-2 pr-4">
                                        <x-filament::badge :color="$log->status->getColor()">
                                            {{ $log->status->getLabel() }}
                                        </x-filament::badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
