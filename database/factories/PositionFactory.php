<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'code' => strtoupper(fake()->unique()->lexify('P??')),
            'name_ms' => 'Jawatan '.fake()->jobTitle(),
            'name_en' => fake()->jobTitle(),
            'approved_headcount' => 1,
            'is_active' => true,
        ];
    }
}
