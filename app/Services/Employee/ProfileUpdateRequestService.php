<?php

declare(strict_types=1);

namespace App\Services\Employee;

use App\Enums\DocumentCategory;
use App\Enums\ProfileUpdateStatus;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Models\Employee;
use App\Models\EmployeeChild;
use App\Models\EmployeeDocument;
use App\Models\EmployeeEducation;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeExperience;
use App\Models\EmployeeSpouse;
use App\Models\EmployeeTraining;
use App\Models\Employment;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

class ProfileUpdateRequestService
{
    /**
     * Allowed employee scalar fields that staff may request to update via ESS.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'photo_path',
        'first_name',
        'last_name',
        'full_name',
        'ic_no',
        'old_ic_no',
        'ic_color',
        'passport_no',
        'date_of_birth',
        'place_of_birth',
        'gender',
        'race',
        'religion',
        'blood_type',
        'education_level',
        'marital_status',
        'family_members_count',
        'nationality',
        'phone',
        'personal_email',
        'permanent_address',
        'correspondence_address',
        'bank_name',
        'bank_account_no',
        'epf_no',
        'socso_no',
        'income_tax_no',
        'pcb_category',
        'has_zakat',
        'zakat_amount_sen',
        'epf_employee_rate',
    ];

    /**
     * Allowed relation lists that staff may manage via ESS.
     *
     * @var list<string>
     */
    public const ALLOWED_RELATIONS = [
        'spouses',
        'children',
        'emergency_contacts',
        'educations',
        'experiences',
        'trainings',
        'documents',
    ];

    /**
     * @var list<string>
     */
    private const BOOLEAN_FIELDS = ['has_zakat'];

    /**
     * @var list<string>
     */
    private const INT_FIELDS = ['family_members_count', 'zakat_amount_sen'];

    /**
     * @var list<string>
     */
    private const FLOAT_FIELDS = ['epf_employee_rate'];

    /**
     * @var list<string>
     */
    private const DATE_FIELDS = ['date_of_birth'];

    /**
     * Build a normalized snapshot of all editable relation lists for form pre-fill and diffing.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function snapshotRelations(Employment $employment): array
    {
        $employment->loadMissing([
            'employee.spouses',
            'employee.children',
            'employee.emergencyContacts',
            'employee.educations',
            'employee.experiences',
            'employee.documents',
            'trainings',
        ]);

        $employee = $employment->employee;

        return [
            'spouses' => $employee->spouses
                ->sortBy('id')
                ->map(fn (EmployeeSpouse $item): array => [
                    'id' => $item->getKey(),
                    'name' => $item->name,
                    'ic_no' => $item->ic_no,
                    'is_working' => (bool) $item->is_working,
                    'employer_name' => $item->employer_name,
                    'phone' => $item->phone,
                ])
                ->values()
                ->all(),
            'children' => $employee->children
                ->sortBy('id')
                ->map(fn (EmployeeChild $item): array => [
                    'id' => $item->getKey(),
                    'name' => $item->name,
                    'ic_or_birth_cert_no' => $item->ic_or_birth_cert_no,
                    'date_of_birth' => $this->normalizeDate($item->date_of_birth),
                    'is_studying_tertiary' => (bool) $item->is_studying_tertiary,
                    'is_disabled' => (bool) $item->is_disabled,
                ])
                ->values()
                ->all(),
            'emergency_contacts' => $employee->emergencyContacts
                ->sortBy('id')
                ->map(fn (EmployeeEmergencyContact $item): array => [
                    'id' => $item->getKey(),
                    'name' => $item->name,
                    'relationship' => $item->relationship,
                    'phone' => $item->phone,
                    'address' => $item->address,
                    'is_primary' => (bool) $item->is_primary,
                ])
                ->values()
                ->all(),
            'educations' => $employee->educations
                ->sortBy('id')
                ->map(fn (EmployeeEducation $item): array => [
                    'id' => $item->getKey(),
                    'level' => $item->level,
                    'institution' => $item->institution,
                    'field_of_study' => $item->field_of_study,
                    'year_completed' => $item->year_completed !== null ? (int) $item->year_completed : null,
                    'grade_or_cgpa' => $item->grade_or_cgpa,
                    'certificate_name' => $item->certificate_name,
                ])
                ->values()
                ->all(),
            'experiences' => $employee->experiences
                ->sortBy('id')
                ->map(fn (EmployeeExperience $item): array => [
                    'id' => $item->getKey(),
                    'employer_name' => $item->employer_name,
                    'position_title' => $item->position_title,
                    'start_date' => $this->normalizeDate($item->start_date),
                    'end_date' => $this->normalizeDate($item->end_date),
                    'responsibilities' => $item->responsibilities,
                ])
                ->values()
                ->all(),
            'trainings' => $employment->trainings
                ->sortBy('id')
                ->map(fn (EmployeeTraining $item): array => [
                    'id' => $item->getKey(),
                    'title' => $item->title,
                    'provider' => $item->provider,
                    'certificate_no' => $item->certificate_no,
                    'training_type' => $item->training_type->value,
                    'status' => $item->status->value,
                    'start_date' => $item->start_date?->toDateString(),
                    'end_date' => $item->end_date?->toDateString(),
                    'duration_hours' => $item->duration_hours !== null ? round((float) $item->duration_hours, 2) : null,
                    'cost_sen' => (int) $item->cost_sen,
                    'expires_at' => $item->expires_at?->toDateString(),
                    'certificate_path' => $item->certificate_path,
                    'original_filename' => $item->original_filename,
                    'notes' => $item->notes,
                ])
                ->values()
                ->all(),
            'documents' => $employee->documents
                ->sortBy('id')
                ->map(fn (EmployeeDocument $item): array => [
                    'id' => $item->getKey(),
                    'category' => $item->category->value,
                    'title' => $item->title,
                    'expires_at' => $item->expires_at?->toDateString(),
                    'file_path' => $item->file_path,
                    'original_filename' => $item->original_filename,
                    'notes' => $item->notes,
                ])
                ->values()
                ->all(),
        ];
    }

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

        if (array_key_exists('zakat_amount_rm', $input) && ! array_key_exists('zakat_amount_sen', $input)) {
            $rawZakat = $input['zakat_amount_rm'];
            $input['zakat_amount_sen'] = MoneyHelper::toCents(
                is_string($rawZakat) || is_int($rawZakat) || is_float($rawZakat) ? $rawZakat : 0,
            );
        }

        $changes = [];
        $previous = [];

        foreach (self::ALLOWED_FIELDS as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $newValue = $this->normalizeFieldValue($field, $input[$field]);
            $currentValue = $this->normalizeFieldValue($field, $employee->getAttribute($field));

            if ($field === 'ic_no' && is_string($newValue) && $newValue !== '') {
                $icHash = MalaysianIcParser::hash($newValue);
                $duplicateExists = Employee::query()
                    ->where('ic_no_hash', $icHash)
                    ->whereKeyNot($employee->getKey())
                    ->exists();

                if ($duplicateExists) {
                    throw new LogicException(__('hrppn.errors.profile_update_duplicate_ic'));
                }
            }

            if ($newValue !== $currentValue) {
                $changes[$field] = $newValue;
                $previous[$field] = $currentValue;
            }
        }

        $currentRelations = $this->snapshotRelations($employment);
        foreach (self::ALLOWED_RELATIONS as $relation) {
            if (! array_key_exists($relation, $input) || ! is_array($input[$relation])) {
                continue;
            }

            $submittedList = $this->normalizeRelationList($relation, $input[$relation]);
            $currentList = $currentRelations[$relation];

            if ($submittedList !== $currentList) {
                $changes[$relation] = $submittedList;
                $previous[$relation] = $currentList;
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
            /** @var Employment $employment */
            $employment = Employment::query()->withoutGlobalScope('branch')->findOrFail($locked->employment_id);

            $updates = [];
            foreach ($locked->payload as $field => $value) {
                if (in_array($field, self::ALLOWED_FIELDS, true)) {
                    $updates[$field] = $value;
                }
            }

            if ($updates !== []) {
                if (isset($updates['ic_no']) && is_string($updates['ic_no']) && $updates['ic_no'] !== '') {
                    $icHash = MalaysianIcParser::hash($updates['ic_no']);
                    $duplicateExists = Employee::query()
                        ->where('ic_no_hash', $icHash)
                        ->whereKeyNot($employee->getKey())
                        ->exists();

                    if ($duplicateExists) {
                        throw new LogicException(__('hrppn.errors.profile_update_duplicate_ic'));
                    }
                }

                $employee->update($updates);
            }

            foreach (self::ALLOWED_RELATIONS as $relation) {
                if (isset($locked->payload[$relation]) && is_array($locked->payload[$relation])) {
                    $this->applyRelationSync($employment, $employee, $relation, $locked->payload[$relation]);
                }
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

    private function normalizeFieldValue(string $field, mixed $raw): mixed
    {
        if (in_array($field, self::BOOLEAN_FIELDS, true)) {
            return (bool) $raw;
        }

        if (in_array($field, self::INT_FIELDS, true)) {
            if ($raw === null || $raw === '') {
                return $field === 'zakat_amount_sen' ? 0 : null;
            }

            return (int) $raw;
        }

        if (in_array($field, self::FLOAT_FIELDS, true)) {
            if ($raw === null || $raw === '') {
                return null;
            }

            return round((float) $raw, 2);
        }

        if (in_array($field, self::DATE_FIELDS, true)) {
            return $this->normalizeDate($raw);
        }

        if ($raw instanceof BackedEnum) {
            return (string) $raw->value;
        }

        $str = is_string($raw) ? trim($raw) : ($raw === null ? null : trim((string) $raw));
        if ($str === null || $str === '') {
            return null;
        }

        if ($field === 'ic_no') {
            $digits = MalaysianIcParser::normalize($str);

            return strlen($digits) === 12 ? MalaysianIcParser::format($digits) : $str;
        }

        return $str;
    }

    private function normalizeDate(mixed $raw): ?string
    {
        if ($raw instanceof CarbonInterface) {
            return $raw->toDateString();
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return substr(trim($raw), 0, 10);
    }

    private function normalizeTrimmedString(mixed $raw): ?string
    {
        if ($raw instanceof BackedEnum) {
            return (string) $raw->value;
        }

        if ($raw === null) {
            return null;
        }

        $str = trim((string) $raw);

        return $str === '' ? null : $str;
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizeRelationList(string $relation, array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $entry = match ($relation) {
                'spouses' => $this->normalizeSpouseItem($item),
                'children' => $this->normalizeChildItem($item),
                'emergency_contacts' => $this->normalizeEmergencyContactItem($item),
                'educations' => $this->normalizeEducationItem($item),
                'experiences' => $this->normalizeExperienceItem($item),
                'trainings' => $this->normalizeTrainingItem($item),
                'documents' => $this->normalizeDocumentItem($item),
                default => null,
            };

            if ($entry !== null) {
                $normalized[] = $entry;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeSpouseItem(array $item): ?array
    {
        $name = $this->normalizeTrimmedString($item['name'] ?? null);
        if ($name === null) {
            return null;
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'name' => $name,
            'ic_no' => $this->normalizeTrimmedString($item['ic_no'] ?? null),
            'is_working' => (bool) ($item['is_working'] ?? false),
            'employer_name' => $this->normalizeTrimmedString($item['employer_name'] ?? null),
            'phone' => $this->normalizeTrimmedString($item['phone'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeChildItem(array $item): ?array
    {
        $name = $this->normalizeTrimmedString($item['name'] ?? null);
        if ($name === null) {
            return null;
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'name' => $name,
            'ic_or_birth_cert_no' => $this->normalizeTrimmedString($item['ic_or_birth_cert_no'] ?? null),
            'date_of_birth' => $this->normalizeDate($item['date_of_birth'] ?? null),
            'is_studying_tertiary' => (bool) ($item['is_studying_tertiary'] ?? false),
            'is_disabled' => (bool) ($item['is_disabled'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeEmergencyContactItem(array $item): ?array
    {
        $name = $this->normalizeTrimmedString($item['name'] ?? null);
        $phone = $this->normalizeTrimmedString($item['phone'] ?? null);
        if ($name === null || $phone === null) {
            return null;
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'name' => $name,
            'relationship' => $this->normalizeTrimmedString($item['relationship'] ?? null) ?? '-',
            'phone' => $phone,
            'address' => $this->normalizeTrimmedString($item['address'] ?? null),
            'is_primary' => (bool) ($item['is_primary'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeEducationItem(array $item): ?array
    {
        $level = $this->normalizeTrimmedString($item['level'] ?? null);
        $institution = $this->normalizeTrimmedString($item['institution'] ?? null);
        if ($level === null || $institution === null) {
            return null;
        }

        $yearRaw = $item['year_completed'] ?? null;

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'level' => $level,
            'institution' => $institution,
            'field_of_study' => $this->normalizeTrimmedString($item['field_of_study'] ?? null),
            'year_completed' => is_numeric($yearRaw) ? (int) $yearRaw : null,
            'grade_or_cgpa' => $this->normalizeTrimmedString($item['grade_or_cgpa'] ?? null),
            'certificate_name' => $this->normalizeTrimmedString($item['certificate_name'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeExperienceItem(array $item): ?array
    {
        $employerName = $this->normalizeTrimmedString($item['employer_name'] ?? null);
        $positionTitle = $this->normalizeTrimmedString($item['position_title'] ?? null);
        if ($employerName === null || $positionTitle === null) {
            return null;
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'employer_name' => $employerName,
            'position_title' => $positionTitle,
            'start_date' => $this->normalizeDate($item['start_date'] ?? null),
            'end_date' => $this->normalizeDate($item['end_date'] ?? null),
            'responsibilities' => $this->normalizeTrimmedString($item['responsibilities'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeTrainingItem(array $item): ?array
    {
        $title = $this->normalizeTrimmedString($item['title'] ?? null);
        if ($title === null) {
            return null;
        }

        $costSen = isset($item['cost_sen']) && is_numeric($item['cost_sen'])
            ? (int) $item['cost_sen']
            : MoneyHelper::toCents(
                is_string($item['cost_rm'] ?? null) || is_int($item['cost_rm'] ?? null) || is_float($item['cost_rm'] ?? null)
                    ? $item['cost_rm']
                    : 0,
            );

        $durationRaw = $item['duration_hours'] ?? null;
        $certPath = $this->normalizeTrimmedString($item['certificate_path'] ?? null);
        $origFilename = $this->normalizeTrimmedString($item['original_filename'] ?? null);
        if ($certPath !== null && $origFilename === null) {
            $origFilename = basename($certPath);
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'title' => $title,
            'provider' => $this->normalizeTrimmedString($item['provider'] ?? null),
            'certificate_no' => $this->normalizeTrimmedString($item['certificate_no'] ?? null),
            'training_type' => $this->normalizeTrimmedString($item['training_type'] ?? null) ?? TrainingType::External->value,
            'status' => $this->normalizeTrimmedString($item['status'] ?? null) ?? TrainingStatus::Completed->value,
            'start_date' => $this->normalizeDate($item['start_date'] ?? null),
            'end_date' => $this->normalizeDate($item['end_date'] ?? null),
            'duration_hours' => is_numeric($durationRaw) ? round((float) $durationRaw, 2) : null,
            'cost_sen' => $costSen,
            'expires_at' => $this->normalizeDate($item['expires_at'] ?? null),
            'certificate_path' => $certPath,
            'original_filename' => $origFilename,
            'notes' => $this->normalizeTrimmedString($item['notes'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalizeDocumentItem(array $item): ?array
    {
        $title = $this->normalizeTrimmedString($item['title'] ?? null);
        $filePath = $this->normalizeTrimmedString($item['file_path'] ?? null);
        if ($title === null || $filePath === null) {
            return null;
        }

        $origFilename = $this->normalizeTrimmedString($item['original_filename'] ?? null);
        if ($origFilename === null) {
            $origFilename = basename($filePath);
        }

        return [
            'id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
            'category' => $this->normalizeTrimmedString($item['category'] ?? null) ?? DocumentCategory::Other->value,
            'title' => $title,
            'expires_at' => $this->normalizeDate($item['expires_at'] ?? null),
            'file_path' => $filePath,
            'original_filename' => $origFilename,
            'notes' => $this->normalizeTrimmedString($item['notes'] ?? null),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $items
     */
    private function applyRelationSync(Employment $employment, Employee $employee, string $relation, array $items): void
    {
        /** @var class-string<Model> $modelClass */
        [$modelClass, $scopeColumn, $scopeValue] = match ($relation) {
            'spouses' => [EmployeeSpouse::class, 'employee_id', $employee->getKey()],
            'children' => [EmployeeChild::class, 'employee_id', $employee->getKey()],
            'emergency_contacts' => [EmployeeEmergencyContact::class, 'employee_id', $employee->getKey()],
            'educations' => [EmployeeEducation::class, 'employee_id', $employee->getKey()],
            'experiences' => [EmployeeExperience::class, 'employee_id', $employee->getKey()],
            'trainings' => [EmployeeTraining::class, 'employment_id', $employment->getKey()],
            'documents' => [EmployeeDocument::class, 'employee_id', $employee->getKey()],
            default => throw new LogicException("Unsupported relation: {$relation}"),
        };

        $keptIds = [];

        foreach ($items as $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }

            $itemId = isset($rawItem['id']) && is_numeric($rawItem['id']) ? (int) $rawItem['id'] : null;
            $attributes = $this->buildRelationPersistenceAttributes($employment, $employee, $relation, $rawItem);

            if ($itemId !== null) {
                $existing = $modelClass::query()
                    ->withoutGlobalScope('branch')
                    ->where($scopeColumn, $scopeValue)
                    ->find($itemId);

                if ($existing !== null) {
                    $existing->update($attributes);
                    $keptIds[] = $existing->getKey();

                    continue;
                }
            }

            $created = $modelClass::query()->create($attributes);
            $keptIds[] = $created->getKey();
        }

        $deleteQuery = $modelClass::query()
            ->withoutGlobalScope('branch')
            ->where($scopeColumn, $scopeValue);

        if ($keptIds !== []) {
            $deleteQuery->whereNotIn('id', $keptIds);
        }

        $deleteQuery->delete();
    }

    /**
     * @param  array<string, mixed>  $rawItem
     * @return array<string, mixed>
     */
    private function buildRelationPersistenceAttributes(Employment $employment, Employee $employee, string $relation, array $rawItem): array
    {
        $attributes = $rawItem;
        unset($attributes['id'], $attributes['cost_rm']);

        if ($relation === 'trainings') {
            $attributes['branch_id'] = $employment->branch_id;
            $attributes['employee_id'] = $employee->getKey();
            $attributes['employment_id'] = $employment->getKey();
            $attributes['certificate_disk'] = 'private';

            return $attributes;
        }

        if ($relation === 'documents') {
            $attributes['branch_id'] = $employment->branch_id;
            $attributes['employee_id'] = $employee->getKey();
            $attributes['disk'] = 'private';

            $filePath = (string) ($attributes['file_path'] ?? '');
            $fileSize = 0;
            $mimeType = null;
            if ($filePath !== '' && Storage::disk('private')->exists($filePath)) {
                $fileSize = Storage::disk('private')->size($filePath);
                $mimeType = Storage::disk('private')->mimeType($filePath) ?: null;
            }
            $attributes['file_size'] = $fileSize;
            $attributes['mime_type'] = $mimeType;
            if (empty($attributes['original_filename'])) {
                $attributes['original_filename'] = basename($filePath);
            }

            return $attributes;
        }

        $attributes['employee_id'] = $employee->getKey();

        return $attributes;
    }
}
