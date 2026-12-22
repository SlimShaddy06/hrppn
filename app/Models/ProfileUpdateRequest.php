<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BloodType;
use App\Enums\EducationLevel;
use App\Enums\Gender;
use App\Enums\IcColor;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\ProfileUpdateStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Services\Employee\ProfileUpdateRequestService;
use App\Support\MoneyHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property int $employee_id
 * @property int $user_id
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $previous_snapshot
 * @property string|null $reason
 * @property ProfileUpdateStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_notes
 * @property-read Branch $branch
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read User $user
 * @property-read User|null $reviewer
 */
class ProfileUpdateRequest extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'user_id',
        'payload',
        'previous_snapshot',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'previous_snapshot' => 'encrypted:array',
            'status' => ProfileUpdateStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'reviewed_by', 'reviewed_at', 'decision_notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function getSummaryAttribute(): string
    {
        $labels = [];
        foreach ($this->payload as $field => $value) {
            if ($field === 'new_emergency_contact' && is_array($value)) {
                $name = (string) ($value['name'] ?? '-');
                $rel = (string) ($value['relationship'] ?? '-');
                $phone = (string) ($value['phone'] ?? '-');
                $labels[] = __('hrppn.resources.profile_update_request.fields.new_emergency_contact').": + {$name} ({$rel}, {$phone})";

                continue;
            }

            if ($field === 'new_child' && is_array($value)) {
                $name = (string) ($value['name'] ?? '-');
                $labels[] = __('hrppn.resources.profile_update_request.fields.new_child').": + {$name}";

                continue;
            }

            if (in_array($field, ProfileUpdateRequestService::ALLOWED_RELATIONS, true) && is_array($value)) {
                $fieldLabel = __("hrppn.resources.profile_update_request.fields.{$field}");
                $oldItems = is_array($this->previous_snapshot[$field] ?? null) ? $this->previous_snapshot[$field] : [];
                $titles = collect($value)
                    ->filter(fn (mixed $item): bool => is_array($item))
                    ->map(fn (array $item): string => (string) ($item['name'] ?? $item['title'] ?? $item['employer_name'] ?? $item['institution'] ?? '-'))
                    ->take(3)
                    ->implode(', ');
                $suffix = count($value) > 3 ? ', ...' : '';
                $preview = $titles !== '' ? " ({$titles}{$suffix})" : '';
                $labels[] = "{$fieldLabel}: ".count($oldItems).' → '.count($value)." {$preview}";

                continue;
            }

            $fieldLabel = __("hrppn.resources.profile_update_request.fields.{$field}");
            $oldVal = $this->formatSummaryFieldValue($field, $this->previous_snapshot[$field] ?? null);
            $newVal = $this->formatSummaryFieldValue($field, $value);
            $labels[] = "{$fieldLabel}: {$oldVal} → {$newVal}";
        }

        return implode(' | ', $labels);
    }

    private function formatSummaryFieldValue(string $field, mixed $raw): string
    {
        if ($raw === null || $raw === '') {
            return '-';
        }

        if ($field === 'photo_path') {
            return basename((string) $raw);
        }

        if ($field === 'has_zakat') {
            return (bool) $raw ? __('hrppn.common.yes') : __('hrppn.common.no');
        }

        if ($field === 'zakat_amount_sen') {
            return MoneyHelper::formatCents(is_numeric($raw) ? (int) $raw : 0);
        }

        $enumLabel = match ($field) {
            'ic_color' => IcColor::tryFrom((string) $raw)?->getLabel(),
            'gender' => Gender::tryFrom((string) $raw)?->getLabel(),
            'blood_type' => BloodType::tryFrom((string) $raw)?->getLabel(),
            'education_level' => EducationLevel::tryFrom((string) $raw)?->getLabel(),
            'marital_status' => MaritalStatus::tryFrom((string) $raw)?->getLabel(),
            'pcb_category' => PcbCategory::tryFrom((string) $raw)?->getLabel(),
            default => null,
        };

        if ($enumLabel !== null) {
            return $enumLabel;
        }

        return is_scalar($raw) ? (string) $raw : '-';
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
