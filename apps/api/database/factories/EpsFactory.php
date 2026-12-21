<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Models\Eps;
use App\Models\Rqps;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Eps>
 */
class EpsFactory extends Factory
{
    protected $model = Eps::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'rqps_id' => fn (array $attributes): string => Rqps::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'code' => fake()->unique()->bothify('EPS-####/####'),
            'revision' => 'Rev. '.fake()->numberBetween(0, 3),
            'process' => fake()->randomElement(WeldingProcess::cases()),
            'description' => fake()->optional()->paragraph(),
            'essential_parameters' => fake()->optional()->paragraph(),
            'status' => DocumentStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
