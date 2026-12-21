<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WelderStatus;
use App\Models\Tenant;
use App\Models\Welder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Welder>
 */
class WelderFactory extends Factory
{
    protected $model = Welder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'sinete' => strtoupper(fake()->unique()->bothify('??-###')),
            'registration_code' => fake()->numerify('MAT-####'),
            'status' => fake()->randomElement(WelderStatus::cases()),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
