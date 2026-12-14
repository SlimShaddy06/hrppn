<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmploymentStatus;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employment>
 */
class EmploymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'branch_id' => Branch::factory(),
            'staff_no' => strtoupper(fake()->unique()->bothify('PPK????-####')),
            'employment_type_id' => fn (): int => (int) (EmploymentType::query()->value('id') ?? 1),
            'joined_at' => now()->toDateString(),
            'current_basic_salary_sen' => 250000,
            'status' => EmploymentStatus::Active,
            'is_archived' => false,
        ];
    }
}
