<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\Welder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Joint>
 */
class JointFactory extends Factory
{
    protected $model = Joint::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'project_id' => fn (array $attributes): string => Project::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'code' => fake()->unique()->bothify('J-####'),
            'welder_id' => fn (array $attributes): string => Welder::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'eps_id' => fn (array $attributes): string => Eps::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'joint_type' => fake()->randomElement(JointType::cases()),
            'position' => fake()->randomElement(WeldingPosition::cases()),
            'consumable_id' => fn (array $attributes): ?string => fake()->boolean(50)
                ? Consumable::factory()->create(['tenant_id' => $attributes['tenant_id']])->getKey()
                : null,
            'equipment_id' => fn (array $attributes): ?string => fake()->boolean(50)
                ? Equipment::factory()->create(['tenant_id' => $attributes['tenant_id']])->getKey()
                : null,
            'weld_date' => fake()->optional()->date(),
            'inspection_date' => null,
            'status' => JointStatus::Pending,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
