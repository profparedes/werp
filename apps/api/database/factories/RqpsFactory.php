<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Models\Rqps;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rqps>
 */
class RqpsFactory extends Factory
{
    protected $model = Rqps::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $issue = now()->subMonths(fake()->numberBetween(3, 12));

        return [
            'tenant_id' => Tenant::factory(),
            'code' => fake()->unique()->bothify('RQPS-####/####'),
            'title' => 'RQPS '.fake()->sentence(4),
            'process' => fake()->randomElement(WeldingProcess::cases()),
            'standard' => fake()->randomElement(WeldingStandard::cases()),
            'thickness_range' => fake()->randomElement(['2,5 a 10,0 mm', '3,0 a 12,7 mm', '6,0 a 20,0 mm']),
            'revision' => 'Rev. '.fake()->numberBetween(0, 3),
            'issue_date' => $issue->toDateString(),
            'expiration_date' => $issue->copy()->addYear()->toDateString(),
            'status' => DocumentStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
