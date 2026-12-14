<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use App\Models\Concerns\HasLocalizedName;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $code
 * @property string $name_ms
 * @property string $name_en
 * @property string $subject_ms
 * @property string $subject_en
 * @property string $body_ms
 * @property string $body_en
 * @property bool $is_active
 * @property-read string $localized_name
 */
class LetterTemplate extends Model
{
    use HasAuditColumns, HasLocalizedName, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'code',
        'name_ms',
        'name_en',
        'subject_ms',
        'subject_en',
        'body_ms',
        'body_en',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('branch_or_global', function (Builder $builder): void {
            $branchId = app(BranchContext::class)->id();

            if ($branchId !== null) {
                $col = $builder->getModel()->qualifyColumn('branch_id');
                $builder->where(function (Builder $query) use ($branchId, $col): void {
                    $query->whereNull($col)->orWhere($col, $branchId);
                });
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
