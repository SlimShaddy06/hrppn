<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'department_id' => Department::factory(),
            'code' => strtoupper(fake()->unique()->lexify('U??')),
            'name_ms' => 'Unit '.fake()->word(),
            'name_en' => fake()->word().' Unit',
            'is_active' => true,
        ];
    }
}
