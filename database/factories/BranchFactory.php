<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BranchType;
use App\Enums\TerengganuDistrict;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'PPK-'.strtoupper(fake()->unique()->lexify('???'));

        return [
            'type' => BranchType::PPK,
            'code' => $code,
            'name' => 'PPK '.fake()->city(),
            'address' => fake()->address(),
            'phone' => '09-'.fake()->numerify('#######'),
            'email' => strtolower($code).'@ppnt.test',
            'district' => fake()->randomElement(TerengganuDistrict::cases()),
            'state_code' => 'TRG',
            'weekend_days' => config('hrppn.organization.default_weekend_days', ['friday', 'saturday']),
            'is_active' => true,
        ];
    }

    public function ppn(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => BranchType::PPN,
            'code' => 'PPNT',
            'name' => 'Pertubuhan Peladang Negeri Terengganu',
            'district' => TerengganuDistrict::KualaTerengganu,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
