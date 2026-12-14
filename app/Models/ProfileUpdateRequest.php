<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProfileUpdateStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Support\MalaysianIcParser;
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

            if ($field === 'bank_account_no') {
                $oldMasked = MalaysianIcParser::maskAccountNo(is_string($this->previous_snapshot[$field] ?? null) ? $this->previous_snapshot[$field] : null);
                $newMasked = MalaysianIcParser::maskAccountNo(is_string($value) ? $value : null);
                $labels[] = __('hrppn.resources.profile_update_request.fields.bank_account_no').": {$oldMasked} → {$newMasked}";

                continue;
            }

            $fieldLabel = __("hrppn.resources.profile_update_request.fields.{$field}");
            $oldVal = is_string($this->previous_snapshot[$field] ?? null) ? $this->previous_snapshot[$field] : '-';
            $newVal = is_string($value) ? $value : '-';
            $labels[] = "{$fieldLabel}: {$oldVal} → {$newVal}";
        }

        return implode(' | ', $labels);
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
