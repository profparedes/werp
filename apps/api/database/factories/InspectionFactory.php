<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inspection>
 */
class InspectionFactory extends Factory
{
    protected $model = Inspection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'joint_id' => fn (array $attributes): string => Joint::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'inspector_id' => fn (array $attributes): string => Inspector::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'type' => fake()->randomElement(InspectionType::cases()),
            'code' => fake()->unique()->bothify('LAU-####/####'),
            'inspection_date' => now()->toDateString(),
            'result' => InspectionResult::Pending,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
