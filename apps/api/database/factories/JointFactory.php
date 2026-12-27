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
use App\Models\Rqs;
use App\Models\Tenant;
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
            'rqs_id' => function (array $attributes): string {
                $welderId = isset($attributes['welder_id']) && is_string($attributes['welder_id'])
                    ? $attributes['welder_id']
                    : null;

                if ($welderId !== null && $welderId !== '') {
                    $existingRqsId = $this->findRqsForWelder(
                        (string) $attributes['tenant_id'],
                        $welderId
                    );

                    if ($existingRqsId !== null) {
                        return $existingRqsId;
                    }

                    return Rqs::factory()
                        ->create([
                            'tenant_id' => $attributes['tenant_id'],
                            'welder_id' => $welderId,
                        ])
                        ->getKey();
                }

                return Rqs::factory()
                    ->create(['tenant_id' => $attributes['tenant_id']])
                    ->getKey();
            },
            'welder_id' => function (array $attributes): ?string {
                $rqsId = $attributes['rqs_id'] ?? null;

                if (! is_string($rqsId) || $rqsId === '') {
                    return null;
                }

                $welderId = Rqs::withoutGlobalScope('tenant')
                    ->whereKey($rqsId)
                    ->value('welder_id');

                return is_string($welderId) && $welderId !== '' ? $welderId : null;
            },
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

    private function findRqsForWelder(string $tenantId, string $welderId): ?string
    {
        $rqs = Rqs::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('welder_id', $welderId)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('expiration_date')
            ->orderByDesc('issue_date')
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->value('id');

        return is_string($rqs) && $rqs !== '' ? $rqs : null;
    }
}
