<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeChild extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'name',
        'ic_or_birth_cert_no',
        'date_of_birth',
        'is_studying_tertiary',
        'is_disabled',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'ic_or_birth_cert_no',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ic_or_birth_cert_no' => 'encrypted',
            'date_of_birth' => 'date',
            'is_studying_tertiary' => 'boolean',
            'is_disabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
