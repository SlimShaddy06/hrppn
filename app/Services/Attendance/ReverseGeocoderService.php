<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceLog;
use App\Models\Branch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ReverseGeocoderService
{
    public function resolve(
        ?float $lat,
        ?float $lng,
        ?Branch $branch = null,
        ?bool $withinGeofence = null,
    ): ?string {
        if ($lat === null || $lng === null) {
            return null;
        }

        $geocoded = $this->reverseGeocode($lat, $lng);
        if ($geocoded !== null) {
            return $geocoded;
        }

        if ($withinGeofence === true && $branch !== null) {
            return $branch->name;
        }

        return number_format($lat, 5, '.', '').', '.number_format($lng, 5, '.', '');
    }

    /**
     * Pure in-memory location resolver for table/page rendering (zero HTTP calls, zero DB writes).
     */
    public function resolveForLog(AttendanceLog $log, string $direction): ?string
    {
        $isClockIn = $direction === 'in';
        $stored = $isClockIn ? $log->clock_in_location : $log->clock_out_location;

        if ($stored !== null && $stored !== '') {
            return $stored;
        }

        $lat = $isClockIn ? $log->clock_in_lat : $log->clock_out_lat;
        $lng = $isClockIn ? $log->clock_in_lng : $log->clock_out_lng;

        if ($lat === null || $lng === null) {
            $timestamp = $isClockIn ? $log->clock_in_at : $log->clock_out_at;

            if ($timestamp !== null && $log->source === 'biometric_csv') {
                return $log->branch->name;
            }

            return null;
        }

        $withinGeofence = $this->isWithinBranchGeofence(
            $log->branch,
            $lat,
            $lng,
            $isClockIn ? $log->is_within_geofence : null,
        );

        if ($withinGeofence === true) {
            return $log->branch->name;
        }

        return number_format($lat, 5, '.', '').', '.number_format($lng, 5, '.', '');
    }

    protected function reverseGeocode(float $lat, float $lng): ?string
    {
        $cacheKey = 'attendance:rev_geo:'.number_format($lat, 4, '.', '').','.number_format($lng, 4, '.', '');
        $store = Cache::store((string) config('hrppn.attendance.geo_cache_store', 'file'));
        $cached = $store->get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if (! (bool) config('hrppn.attendance.reverse_geocode_enabled', true)) {
            return null;
        }

        try {
            $response = Http::timeout(2)
                ->withHeaders([
                    'User-Agent' => config('app.name', 'HRPPN').'/1.0 (attendance-geocoder)',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 18,
                    'addressdetails' => 1,
                    'accept-language' => 'ms,en',
                ]);

            if (! $response->successful()) {
                return null;
            }

            /** @var mixed $payload */
            $payload = $response->json();
            if (! is_array($payload)) {
                return null;
            }

            $formatted = $this->formatNominatimPayload($payload);
            if ($formatted === null) {
                return null;
            }

            $store->put($cacheKey, $formatted, now()->addDays(30));

            return $formatted;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<mixed, mixed>  $payload
     */
    protected function formatNominatimPayload(array $payload): ?string
    {
        $address = is_array($payload['address'] ?? null) ? $payload['address'] : [];

        $candidates = [
            $payload['name'] ?? null,
            $address['building'] ?? null,
            $address['amenity'] ?? null,
            $address['office'] ?? null,
            $address['shop'] ?? null,
            $address['road'] ?? null,
            $address['neighbourhood'] ?? null,
            $address['suburb'] ?? null,
            $address['village'] ?? null,
            $address['city_district'] ?? null,
            $address['town'] ?? null,
            $address['city'] ?? null,
            $address['county'] ?? null,
            $address['state_district'] ?? null,
            $address['state'] ?? null,
        ];

        $parts = [];
        $seen = [];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $clean = trim($candidate);
            if ($clean === '') {
                continue;
            }

            $normalized = mb_strtolower($clean);
            if (isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $parts[] = $clean;

            if (count($parts) >= 4) {
                break;
            }
        }

        if ($parts !== []) {
            return Str::limit(implode(', ', $parts), 250, '');
        }

        $displayName = $payload['display_name'] ?? null;
        if (is_string($displayName) && trim($displayName) !== '') {
            return Str::limit(trim($displayName), 250, '');
        }

        return null;
    }

    protected function isWithinBranchGeofence(Branch $branch, float $lat, float $lng, ?bool $storedWithinGeofence): ?bool
    {
        if ($storedWithinGeofence !== null) {
            return $storedWithinGeofence;
        }

        if ($branch->latitude === null || $branch->longitude === null) {
            return null;
        }

        $earthRadiusM = 6371000.0;
        $dLat = deg2rad($lat - $branch->latitude);
        $dLng = deg2rad($lng - $branch->longitude);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($branch->latitude)) * cos(deg2rad($lat)) * (sin($dLng / 2) ** 2);

        $distanceM = (int) round($earthRadiusM * 2 * atan2(sqrt($a), sqrt(1 - $a)));

        return $distanceM <= max(50, $branch->geofence_radius_meters);
    }
}
