<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $letter_template_id
 * @property int $employment_id
 * @property int $employee_id
 * @property string $reference_no
 * @property string $locale
 * @property string $subject
 * @property string $body_rendered
 * @property Carbon $issued_date
 * @property string|null $pdf_path
 * @property string $pdf_disk
 * @property-read Branch $branch
 * @property-read LetterTemplate $letterTemplate
 * @property-read Employment $employment
 * @property-read Employee $employee
 */
class GeneratedLetter extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'letter_template_id',
        'employment_id',
        'employee_id',
        'reference_no',
        'locale',
        'subject',
        'body_rendered',
        'issued_date',
        'pdf_path',
        'pdf_disk',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_date' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reference_no', 'subject', 'issued_date'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<LetterTemplate, $this>
     */
    public function letterTemplate(): BelongsTo
    {
        return $this->belongsTo(LetterTemplate::class);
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
