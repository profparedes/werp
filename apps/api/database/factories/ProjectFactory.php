<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Project;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->subDays(fake()->numberBetween(10, 60));

        return [
            'tenant_id' => Tenant::factory(),
            'company_id' => fn (array $attributes): string => Company::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'code' => fake()->unique()->bothify('OS-####/##'),
            'name' => fake()->sentence(4),
            'status' => fake()->randomElement(ProjectStatus::cases()),
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(fake()->numberBetween(30, 120))->toDateString(),
            'description' => fake()->optional()->paragraph(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
