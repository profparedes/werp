<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Models\Inspector;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inspector>
 */
class InspectorFactory extends Factory
{
    protected $model = Inspector::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'certification_level' => fake()->randomElement(InspectorCertificationLevel::cases()),
            'modality' => fake()->randomElement(InspectionType::cases()),
            'registration_code' => strtoupper(fake()->unique()->bothify('SNQC-###-??-####')),
            'expiration_date' => now()->addMonths(fake()->numberBetween(6, 24))->toDateString(),
            'status' => InspectorStatus::Active,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
