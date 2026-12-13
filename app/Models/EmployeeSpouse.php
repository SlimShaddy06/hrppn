<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSpouse extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'name',
        'ic_no',
        'is_working',
        'employer_name',
        'phone',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'ic_no',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ic_no' => 'encrypted',
            'is_working' => 'boolean',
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
