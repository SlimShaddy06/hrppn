<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceNoteCategory;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employment;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use LogicException;

class AttendanceService
{
    public function __construct(
        protected SettingsService $settings,
        protected ReverseGeocoderService $geocoder,
    ) {}

    public function haversineDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadiusM = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return (int) round($earthRadiusM * $c);
    }

    public function clockIn(
        Employment $employment,
        CarbonInterface $timestamp,
        ?float $lat = null,
        ?float $lng = null,
        ?string $selfiePath = null,
        bool $enforceGeofence = true,
        ?string $locationName = null,
        ?AttendanceNoteCategory $noteCategory = null,
        ?string $destination = null,
        ?string $notes = null,
    ): AttendanceLog {
        $employment->loadMissing('branch');
        $branch = $employment->branch;

        $workTime = CarbonImmutable::instance($timestamp)->setTimezone('Asia/Kuala_Lumpur');
        $workDate = $workTime->toDateString();

        $existing = AttendanceLog::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereDate('work_date', $workDate)
            ->first();

        if ($existing !== null && $existing->clock_in_at !== null) {
            throw new LogicException(__('hrppn.errors.attendance_already_clocked_in'));
        }

        $distanceM = null;
        $withinGeofence = true;

        if ($branch->latitude !== null && $branch->longitude !== null) {
            if ($lat === null || $lng === null) {
                if ($enforceGeofence) {
                    throw new LogicException(__('hrppn.errors.attendance_location_required'));
                }
                $withinGeofence = false;
            } else {
                $distanceM = $this->haversineDistanceMeters($branch->latitude, $branch->longitude, $lat, $lng);
                $radius = max(50, $branch->geofence_radius_meters);
                $withinGeofence = $distanceM <= $radius;

                if ($enforceGeofence && ! $withinGeofence) {
                    throw new LogicException(__('hrppn.errors.attendance_outside_geofence', [
                        'distance' => $distanceM,
                        'radius' => $radius,
                    ]));
                }
            }
        }

        $startStr = (string) $this->settings->get('organization', 'work_start_time', '08:00', $branch->getKey());
        $scheduledStart = CarbonImmutable::parse("{$workDate} {$startStr}", 'Asia/Kuala_Lumpur');
        $lateMinutes = $workTime->gt($scheduledStart)
            ? (int) $scheduledStart->diffInMinutes($workTime)
            : 0;

        $status = $lateMinutes > 0 ? AttendanceStatus::Late : AttendanceStatus::Present;
        $resolvedLocationName = $this->geocoder->resolve($lat, $lng, $branch, $withinGeofence, $locationName);
        $cleanDestination = $this->cleanText($destination, 180);
        $cleanNotes = $this->cleanText($notes, 1000);

        $attributes = [
            'branch_id' => $employment->branch_id,
            'employee_id' => $employment->employee_id,
            'clock_in_at' => $workTime,
            'clock_in_lat' => $lat,
            'clock_in_lng' => $lng,
            'clock_in_location' => $resolvedLocationName,
            'clock_in_distance_m' => $distanceM,
            'is_within_geofence' => $withinGeofence,
            'selfie_path' => $selfiePath,
            'selfie_disk' => 'private',
            'source' => 'web',
            'status' => $status,
            'late_minutes' => $lateMinutes,
        ];

        if ($noteCategory !== null || $existing === null) {
            $attributes['note_category'] = $noteCategory;
        }
        if ($cleanDestination !== null) {
            $attributes['destination'] = $cleanDestination;
        }
        if ($cleanNotes !== null) {
            $attributes['notes'] = $cleanNotes;
        }

        return AttendanceLog::query()->withoutGlobalScope('branch')->updateOrCreate(
            ['employment_id' => $employment->getKey(), 'work_date' => $workDate],
            $attributes,
        );
    }

    public function clockOut(
        Employment $employment,
        CarbonInterface $timestamp,
        ?float $lat = null,
        ?float $lng = null,
        ?string $locationName = null,
        ?AttendanceNoteCategory $noteCategory = null,
        ?string $destination = null,
        ?string $notes = null,
    ): AttendanceLog {
        $employment->loadMissing('branch');
        $workTime = CarbonImmutable::instance($timestamp)->setTimezone('Asia/Kuala_Lumpur');
        $workDate = $workTime->toDateString();

        /** @var AttendanceLog|null $log */
        $log = AttendanceLog::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereDate('work_date', $workDate)
            ->first();

        if ($log === null || $log->clock_in_at === null) {
            throw new LogicException(__('hrppn.errors.attendance_not_clocked_in'));
        }

        $endStr = (string) $this->settings->get('organization', 'work_end_time', '17:00', $employment->branch_id);
        $scheduledEnd = CarbonImmutable::parse("{$workDate} {$endStr}", 'Asia/Kuala_Lumpur');
        $earlyMinutes = $workTime->lt($scheduledEnd)
            ? (int) $workTime->diffInMinutes($scheduledEnd)
            : 0;

        $status = $log->status;
        if ($earlyMinutes > 0 && $status === AttendanceStatus::Present) {
            $status = AttendanceStatus::EarlyLeave;
        }

        $branch = $employment->branch;
        $sameLocationAsClockIn = $lat !== null
            && $lng !== null
            && $log->clock_in_lat !== null
            && $log->clock_in_lng !== null
            && $log->clock_in_location !== null
            && $log->clock_in_location !== ''
            && abs($lat - $log->clock_in_lat) < 0.0001
            && abs($lng - $log->clock_in_lng) < 0.0001;

        $sanitizedClientLocation = $this->geocoder->sanitizePlaceName($locationName);

        if ($sanitizedClientLocation !== null) {
            if ($lat !== null && $lng !== null) {
                $this->geocoder->rememberCoordinateLocation($lat, $lng, $sanitizedClientLocation);
            }
            $outLocationName = $sanitizedClientLocation;
        } elseif ($sameLocationAsClockIn) {
            $outLocationName = $this->geocoder->sanitizePlaceName($log->clock_in_location)
                ?? $this->geocoder->resolve($lat, $lng, $branch, null);
        } else {
            $outWithinGeofence = null;
            if ($lat !== null && $lng !== null && $branch->latitude !== null && $branch->longitude !== null) {
                $outWithinGeofence = $this->haversineDistanceMeters($branch->latitude, $branch->longitude, $lat, $lng)
                    <= max(50, $branch->geofence_radius_meters);
            }
            $outLocationName = $this->geocoder->resolve($lat, $lng, $branch, $outWithinGeofence, $locationName);
        }

        $updates = [
            'clock_out_at' => $workTime,
            'clock_out_lat' => $lat,
            'clock_out_lng' => $lng,
            'clock_out_location' => $outLocationName,
            'early_leave_minutes' => $earlyMinutes,
            'status' => $status,
        ];

        $cleanDestination = $this->cleanText($destination, 180);
        $cleanNotes = $this->cleanText($notes, 1000);

        if ($noteCategory !== null) {
            $updates['note_category'] = $noteCategory;
        }
        if ($cleanDestination !== null) {
            $updates['destination'] = $cleanDestination;
        }
        if ($cleanNotes !== null) {
            $updates['notes'] = $cleanNotes;
        }

        $log->update($updates);

        return $log->refresh();
    }

    /**
     * Save or update attendance remark/movement note for a specific work date
     * without altering existing clock-in or clock-out timestamps.
     */
    public function saveNote(
        Employment $employment,
        CarbonInterface $date,
        ?AttendanceNoteCategory $noteCategory,
        ?string $destination,
        ?string $notes,
    ): AttendanceLog {
        $employment->loadMissing('branch');
        $workDate = CarbonImmutable::instance($date)->setTimezone('Asia/Kuala_Lumpur')->toDateString();
        $cleanDestination = $this->cleanText($destination, 180);
        $cleanNotes = $this->cleanText($notes, 1000);

        if ($noteCategory === null && $cleanDestination === null && $cleanNotes === null) {
            throw new LogicException(__('hrppn.my_attendance.note_required_error'));
        }

        /** @var AttendanceLog|null $existing */
        $existing = AttendanceLog::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereDate('work_date', $workDate)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'note_category' => $noteCategory,
                'destination' => $cleanDestination,
                'notes' => $cleanNotes,
            ]);

            return $existing->refresh();
        }

        return AttendanceLog::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $employment->branch_id,
            'employment_id' => $employment->getKey(),
            'employee_id' => $employment->employee_id,
            'work_date' => $workDate,
            'is_within_geofence' => true,
            'source' => 'note',
            'status' => AttendanceStatus::Absent,
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
            'note_category' => $noteCategory,
            'destination' => $cleanDestination,
            'notes' => $cleanNotes,
        ]);
    }

    protected function cleanText(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $maxLength);
    }

    /**
     * Import biometric / ZKTeco CSV rows with columns: staff_no,work_date,clock_in,clock_out.
     *
     * @return array{imported: int, errors: list<string>}
     */
    public function importBiometricCsv(Branch $branch, string $csvContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent)) ?: [];
        $imported = 0;
        $errors = [];

        $startStr = (string) $this->settings->get('organization', 'work_start_time', '08:00', $branch->getKey());
        $endStr = (string) $this->settings->get('organization', 'work_end_time', '17:00', $branch->getKey());

        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $cols = str_getcsv($line);
            if ($idx === 0 && strtolower(trim((string) ($cols[0] ?? ''))) === 'staff_no') {
                continue;
            }

            $staffNo = trim((string) ($cols[0] ?? ''));
            $workDateRaw = trim((string) ($cols[1] ?? ''));
            $clockInStr = trim((string) ($cols[2] ?? ''));
            $clockOutStr = trim((string) ($cols[3] ?? ''));

            /** @var Employment|null $employment */
            $employment = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->where('staff_no', $staffNo)
                ->first();

            if ($employment === null) {
                $errors[] = 'Baris '.($idx + 1).": No. Staf tidak ditemui ({$staffNo}).";

                continue;
            }

            $workDate = CarbonImmutable::parse($workDateRaw)->toDateString();
            $clockInAt = $clockInStr !== '' ? CarbonImmutable::parse("{$workDate} {$clockInStr}", 'Asia/Kuala_Lumpur') : null;
            $clockOutAt = $clockOutStr !== '' ? CarbonImmutable::parse("{$workDate} {$clockOutStr}", 'Asia/Kuala_Lumpur') : null;

            $scheduledStart = CarbonImmutable::parse("{$workDate} {$startStr}", 'Asia/Kuala_Lumpur');
            $scheduledEnd = CarbonImmutable::parse("{$workDate} {$endStr}", 'Asia/Kuala_Lumpur');

            $lateMin = $clockInAt !== null && $clockInAt->gt($scheduledStart) ? (int) $scheduledStart->diffInMinutes($clockInAt) : 0;
            $earlyMin = $clockOutAt !== null && $clockOutAt->lt($scheduledEnd) ? (int) $clockOutAt->diffInMinutes($scheduledEnd) : 0;

            $status = match (true) {
                $clockInAt === null => AttendanceStatus::Absent,
                $lateMin > 0 => AttendanceStatus::Late,
                $earlyMin > 0 => AttendanceStatus::EarlyLeave,
                default => AttendanceStatus::Present,
            };

            AttendanceLog::query()->withoutGlobalScope('branch')->updateOrCreate(
                ['employment_id' => $employment->getKey(), 'work_date' => $workDate],
                [
                    'branch_id' => $branch->getKey(),
                    'employee_id' => $employment->employee_id,
                    'clock_in_at' => $clockInAt,
                    'clock_out_at' => $clockOutAt,
                    'clock_in_location' => $clockInAt !== null ? $branch->name : null,
                    'clock_out_location' => $clockOutAt !== null ? $branch->name : null,
                    'is_within_geofence' => true,
                    'source' => 'biometric_csv',
                    'status' => $status,
                    'late_minutes' => $lateMin,
                    'early_leave_minutes' => $earlyMin,
                ],
            );

            $imported++;
        }

        return ['imported' => $imported, 'errors' => $errors];
    }
}
