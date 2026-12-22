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
    private const int MAX_UNCACHED_LOOKUPS_PER_REQUEST = 10;

    public function resolve(
        ?float $lat,
        ?float $lng,
        ?Branch $branch = null,
        ?bool $withinGeofence = null,
        ?string $clientLocationName = null,
    ): ?string {
        if ($lat === null || $lng === null) {
            return null;
        }

        $sanitizedClientName = $this->sanitizePlaceName($clientLocationName);
        if ($sanitizedClientName !== null) {
            $this->rememberCoordinateLocation($lat, $lng, $sanitizedClientName);

            return $sanitizedClientName;
        }

        $geocoded = $this->reverseGeocode($lat, $lng);
        if ($geocoded !== null) {
            return $geocoded;
        }

        return $this->fallbackPlaceName($branch, $withinGeofence);
    }

    public function resolveForLog(AttendanceLog $log, string $direction): ?string
    {
        $isClockIn = $direction === 'in';
        $stored = $this->sanitizePlaceName($isClockIn ? $log->clock_in_location : $log->clock_out_location);

        if ($stored !== null) {
            return $stored;
        }

        $lat = $isClockIn ? $log->clock_in_lat : $log->clock_out_lat;
        $lng = $isClockIn ? $log->clock_in_lng : $log->clock_out_lng;

        $log->loadMissing('branch');

        if ($lat === null || $lng === null) {
            $timestamp = $isClockIn ? $log->clock_in_at : $log->clock_out_at;

            if ($timestamp !== null && $log->source === 'biometric_csv') {
                return $log->branch->name;
            }

            return null;
        }

        // Reuse clock-in place name if clock-out happened at the exact same spot
        if (! $isClockIn
            && $log->clock_in_lat !== null
            && $log->clock_in_lng !== null
            && abs($lat - $log->clock_in_lat) < 0.0001
            && abs($lng - $log->clock_in_lng) < 0.0001
        ) {
            $inLocation = $this->sanitizePlaceName($log->clock_in_location);
            if ($inLocation !== null) {
                $log->forceFill(['clock_out_location' => $inLocation])->saveQuietly();

                return $inLocation;
            }
        }

        $geocoded = $this->reverseGeocode($lat, $lng);
        if ($geocoded !== null) {
            $column = $isClockIn ? 'clock_in_location' : 'clock_out_location';
            $log->forceFill([$column => $geocoded])->saveQuietly();

            return $geocoded;
        }

        $withinGeofence = $this->isWithinBranchGeofence(
            $log->branch,
            $lat,
            $lng,
            $isClockIn ? $log->is_within_geofence : null,
        );

        return $this->fallbackPlaceName($log->branch, $withinGeofence);
    }

    public function sanitizePlaceName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $clean = trim($name);
        if ($clean === '') {
            return null;
        }

        // Reject raw GPS coordinate strings such as "5.31981, 103.13246"
        if (preg_match('/^-?\d+(\.\d+)?\s*,\s*-?\d+(\.\d+)?$/', $clean) === 1) {
            return null;
        }

        return Str::limit($clean, 250, '');
    }

    public function rememberCoordinateLocation(float $lat, float $lng, string $locationName): void
    {
        $cacheKey = $this->cacheKey($lat, $lng);
        $store = Cache::store((string) config('hrppn.attendance.geo_cache_store', 'file'));
        $store->put($cacheKey, $locationName, now()->addDays(30));
    }

    protected function fallbackPlaceName(?Branch $branch, ?bool $withinGeofence): string
    {
        if ($withinGeofence === true && $branch !== null) {
            return $branch->name;
        }

        if ($branch !== null && $branch->district !== null) {
            return $branch->district->getLabel();
        }

        return __('hrppn.resources.attendance_log.fields.location_unavailable');
    }

    protected function cacheKey(float $lat, float $lng): string
    {
        return 'attendance:rev_geo:'.number_format($lat, 4, '.', '').','.number_format($lng, 4, '.', '');
    }

    protected function reverseGeocode(float $lat, float $lng): ?string
    {
        $cacheKey = $this->cacheKey($lat, $lng);
        $store = Cache::store((string) config('hrppn.attendance.geo_cache_store', 'file'));
        $cached = $store->get($cacheKey);
        if (is_string($cached) && ($sanitized = $this->sanitizePlaceName($cached)) !== null) {
            return $sanitized;
        }

        if (! (bool) config('hrppn.attendance.reverse_geocode_enabled', true)) {
            return null;
        }

        $lookups = (int) request()->attributes->get('_geo_lookups', 0);
        if ($lookups >= self::MAX_UNCACHED_LOOKUPS_PER_REQUEST) {
            return null;
        }
        request()->attributes->set('_geo_lookups', $lookups + 1);

        $formatted = $this->fetchFromNominatim($lat, $lng)
            ?? $this->fetchFromBigDataCloud($lat, $lng);

        if ($formatted === null) {
            return null;
        }

        $store->put($cacheKey, $formatted, now()->addDays(30));

        return $formatted;
    }

    protected function fetchFromNominatim(float $lat, float $lng): ?string
    {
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

            return is_array($payload) ? $this->formatNominatimPayload($payload) : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function fetchFromBigDataCloud(float $lat, float $lng): ?string
    {
        try {
            $response = Http::timeout(2)
                ->get('https://api.bigdatacloud.net/data/reverse-geocode-client', [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'localityLanguage' => 'ms',
                ]);

            if (! $response->successful()) {
                return null;
            }

            /** @var mixed $payload */
            $payload = $response->json();
            if (! is_array($payload)) {
                return null;
            }

            return $this->joinUniqueParts([
                $payload['locality'] ?? null,
                $payload['city'] ?? null,
                $payload['principalSubdivision'] ?? null,
            ]);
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

        $formatted = $this->joinUniqueParts([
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
        ]);

        if ($formatted !== null) {
            return $formatted;
        }

        $displayName = $payload['display_name'] ?? null;

        return is_string($displayName) ? $this->sanitizePlaceName($displayName) : null;
    }

    /**
     * @param  list<mixed>  $candidates
     */
    protected function joinUniqueParts(array $candidates): ?string
    {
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

        return $parts !== [] ? Str::limit(implode(', ', $parts), 250, '') : null;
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
