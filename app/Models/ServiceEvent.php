<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceEventType;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property int $employee_id
 * @property ServiceEventType $event_type
 * @property Carbon $event_date
 * @property Carbon|null $effective_date
 * @property string $title
 * @property string|null $description
 * @property array<string, mixed>|null $payload
 */
class ServiceEvent extends Model
{
    use BelongsToBranch, HasAuditColumns;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'event_type',
        'event_date',
        'effective_date',
        'title',
        'description',
        'payload',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => ServiceEventType::class,
            'event_date' => 'date',
            'effective_date' => 'date',
            'payload' => 'array',
        ];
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
}
