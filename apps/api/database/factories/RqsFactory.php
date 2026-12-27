<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RqsStatus;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rqs>
 */
class RqsFactory extends Factory
{
    protected $model = Rqs::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $issue = now()->subMonths(fake()->numberBetween(4, 12));

        return [
            'tenant_id' => Tenant::factory(),
            'welder_id' => fn (array $attributes): string => Welder::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])
                ->getKey(),
            'welder_name' => function (array $attributes): string {
                $welder = isset($attributes['welder_id'])
                    ? Welder::withoutGlobalScope('tenant')->find($attributes['welder_id'])
                    : null;

                return $welder?->name ?? fake()->name();
            },
            'sinete' => function (array $attributes): string {
                $welder = isset($attributes['welder_id'])
                    ? Welder::withoutGlobalScope('tenant')->find($attributes['welder_id'])
                    : null;

                return $welder?->sinete ?? strtoupper(fake()->bothify('??-###'));
            },
            'code' => fake()->unique()->bothify('RQS-####/####'),
            'process' => fake()->randomElement(WeldingProcess::cases()),
            'standard' => fake()->randomElement(WeldingStandard::cases()),
            'position' => fake()->randomElement(WeldingPosition::cases()),
            'thickness_range' => fake()->randomElement(['2,5 a 10,0 mm', '3,0 a 12,7 mm', '6,0 a 20,0 mm']),
            'diameter_range' => fake()->randomElement(['25,4 a 168,3 mm', '33,4 a 114,3 mm', 'n/d']),
            'issue_date' => $issue->toDateString(),
            'expiration_date' => $issue->copy()->addMonths(fake()->numberBetween(6, 24))->toDateString(),
            'status' => RqsStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
