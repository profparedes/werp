<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Eps;
use App\Models\Ieis;
use App\Models\Project;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ieis>
 */
class IeisFactory extends Factory
{
    protected $model = Ieis::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'eps_id' => fn (array $attributes): string => Eps::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'project_id' => fn (array $attributes): string => Project::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'code' => fake()->unique()->bothify('IEIS-####/####'),
            'revision' => 'Rev. '.fake()->numberBetween(0, 3),
            'description' => fake()->optional()->paragraph(),
            'status' => DocumentStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
