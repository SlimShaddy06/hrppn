<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'group' => 'general',
            'key' => fake()->unique()->slug(2, '_'),
            'value' => fake()->word(),
            'type' => 'string',
            'is_encrypted' => false,
            'description_ms' => fake()->sentence(),
            'description_en' => fake()->sentence(),
        ];
    }

    public function global(): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => null,
        ]);
    }
}
