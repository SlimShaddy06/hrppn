<?php

declare(strict_types=1);

namespace App\Services\Employee;

use App\Enums\ProfileUpdateStatus;
use App\Models\Employee;
use App\Models\EmployeeChild;
use App\Models\EmployeeEmergencyContact;
use App\Models\Employment;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class ProfileUpdateRequestService
{
    /**
     * Allowed employee fields that staff may request to update via ESS.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'phone',
        'personal_email',
        'permanent_address',
        'correspondence_address',
        'bank_name',
        'bank_account_no',
    ];

    /**
     * @param  array<string, mixed>  $input
     */
    public function submit(Employment $employment, User $actor, array $input, ?string $reason = null): ProfileUpdateRequest
    {
        $employment->loadMissing('employee');
        /** @var Employee $employee */
        $employee = $employment->employee;

        if ($employee->user_id !== $actor->getKey()) {
            throw new LogicException(__('hrppn.errors.profile_update_not_owner'));
        }

        $changes = [];
        $previous = [];

        foreach (self::ALLOWED_FIELDS as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $raw = $input[$field];
            $newValue = is_string($raw) ? trim($raw) : ($raw === null ? null : (string) $raw);
            $newValue = $newValue === '' ? null : $newValue;

            $currentRaw = $employee->getAttribute($field);
            $currentValue = is_string($currentRaw) ? trim($currentRaw) : ($currentRaw === null ? null : (string) $currentRaw);
            $currentValue = $currentValue === '' ? null : $currentValue;

            if ($newValue !== $currentValue) {
                $changes[$field] = $newValue;
                $previous[$field] = $currentValue;
            }
        }

        if (isset($input['new_emergency_contact']) && is_array($input['new_emergency_contact'])) {
            $ec = $input['new_emergency_contact'];
            if (filled($ec['name'] ?? null) && filled($ec['phone'] ?? null)) {
                $changes['new_emergency_contact'] = [
                    'name' => trim((string) $ec['name']),
                    'relationship' => trim((string) ($ec['relationship'] ?? '-')),
                    'phone' => trim((string) $ec['phone']),
                    'address' => filled($ec['address'] ?? null) ? trim((string) $ec['address']) : null,
                    'is_primary' => (bool) ($ec['is_primary'] ?? false),
                ];
            }
        }

        if (isset($input['new_child']) && is_array($input['new_child'])) {
            $child = $input['new_child'];
            if (filled($child['name'] ?? null)) {
                $changes['new_child'] = [
                    'name' => trim((string) $child['name']),
                    'ic_or_birth_cert_no' => filled($child['ic_or_birth_cert_no'] ?? null) ? trim((string) $child['ic_or_birth_cert_no']) : null,
                    'date_of_birth' => filled($child['date_of_birth'] ?? null) ? (string) $child['date_of_birth'] : null,
                    'is_studying_tertiary' => (bool) ($child['is_studying_tertiary'] ?? false),
                    'is_disabled' => (bool) ($child['is_disabled'] ?? false),
                ];
            }
        }

        if ($changes === []) {
            throw new LogicException(__('hrppn.errors.profile_update_no_changes'));
        }

        return ProfileUpdateRequest::query()->create([
            'branch_id' => $employment->branch_id,
            'employment_id' => $employment->getKey(),
            'employee_id' => $employee->getKey(),
            'user_id' => $actor->getKey(),
            'payload' => $changes,
            'previous_snapshot' => $previous,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'status' => ProfileUpdateStatus::Pending,
        ]);
    }

    public function approve(ProfileUpdateRequest $request, User $reviewer, ?string $notes = null): ProfileUpdateRequest
    {
        return DB::transaction(function () use ($request, $reviewer, $notes): ProfileUpdateRequest {
            /** @var ProfileUpdateRequest $locked */
            $locked = ProfileUpdateRequest::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($request->getKey());

            if ($locked->status !== ProfileUpdateStatus::Pending) {
                throw new LogicException(__('hrppn.errors.profile_update_not_pending'));
            }

            /** @var Employee $employee */
            $employee = Employee::query()->findOrFail($locked->employee_id);

            $updates = [];
            foreach ($locked->payload as $field => $value) {
                if (in_array($field, self::ALLOWED_FIELDS, true)) {
                    $updates[$field] = $value;
                }
            }

            if ($updates !== []) {
                $employee->update($updates);
            }

            if (isset($locked->payload['new_emergency_contact']) && is_array($locked->payload['new_emergency_contact'])) {
                $ec = $locked->payload['new_emergency_contact'];
                EmployeeEmergencyContact::query()->create([
                    'employee_id' => $employee->getKey(),
                    'name' => (string) ($ec['name'] ?? ''),
                    'relationship' => (string) ($ec['relationship'] ?? '-'),
                    'phone' => (string) ($ec['phone'] ?? ''),
                    'address' => $ec['address'] ?? null,
                    'is_primary' => (bool) ($ec['is_primary'] ?? false),
                ]);
            }

            if (isset($locked->payload['new_child']) && is_array($locked->payload['new_child'])) {
                $child = $locked->payload['new_child'];
                EmployeeChild::query()->create([
                    'employee_id' => $employee->getKey(),
                    'name' => (string) ($child['name'] ?? ''),
                    'ic_or_birth_cert_no' => $child['ic_or_birth_cert_no'] ?? null,
                    'date_of_birth' => $child['date_of_birth'] ?? null,
                    'is_studying_tertiary' => (bool) ($child['is_studying_tertiary'] ?? false),
                    'is_disabled' => (bool) ($child['is_disabled'] ?? false),
                ]);
            }

            $locked->update([
                'status' => ProfileUpdateStatus::Approved,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'decision_notes' => $notes,
            ]);

            return $locked->refresh();
        });
    }

    public function reject(ProfileUpdateRequest $request, User $reviewer, string $notes): ProfileUpdateRequest
    {
        return DB::transaction(function () use ($request, $reviewer, $notes): ProfileUpdateRequest {
            /** @var ProfileUpdateRequest $locked */
            $locked = ProfileUpdateRequest::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($request->getKey());

            if ($locked->status !== ProfileUpdateStatus::Pending) {
                throw new LogicException(__('hrppn.errors.profile_update_not_pending'));
            }

            $locked->update([
                'status' => ProfileUpdateStatus::Rejected,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'decision_notes' => $notes,
            ]);

            return $locked->refresh();
        });
    }

    public function cancel(ProfileUpdateRequest $request, User $actor): ProfileUpdateRequest
    {
        return DB::transaction(function () use ($request, $actor): ProfileUpdateRequest {
            /** @var ProfileUpdateRequest $locked */
            $locked = ProfileUpdateRequest::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($request->getKey());

            if ($locked->status !== ProfileUpdateStatus::Pending) {
                throw new LogicException(__('hrppn.errors.profile_update_not_pending'));
            }

            $locked->update([
                'status' => ProfileUpdateStatus::Cancelled,
                'updated_by' => $actor->getKey(),
            ]);

            return $locked->refresh();
        });
    }
}
