<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property DocumentCategory $category
 * @property string $title
 * @property string $disk
 * @property string $file_path
 * @property string $original_filename
 * @property string|null $mime_type
 * @property int $file_size
 * @property Carbon|null $expires_at
 * @property string|null $notes
 */
class EmployeeDocument extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employee_id',
        'category',
        'title',
        'disk',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'expires_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'file_size' => 'integer',
            'expires_at' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['category', 'title', 'original_filename', 'expires_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->isFuture() && now()->diffInDays($this->expires_at) <= $days;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function getSignedDownloadUrl(int $minutes = 15): string
    {
        return URL::temporarySignedRoute(
            'employee-documents.download',
            now()->addMinutes($minutes),
            ['document' => $this->getKey()],
        );
    }
}
