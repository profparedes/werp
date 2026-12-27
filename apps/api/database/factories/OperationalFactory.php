<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OperationalStatus;
use App\Models\Operational;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Operational>
 */
class OperationalFactory extends Factory
{
    protected $model = Operational::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'function' => fake()->randomElement(['Esmerilhador', 'Montador', 'Caldeireiro', 'Ajudante de Produção', 'Operador de Máquina']),
            'registration_code' => fake()->numerify('MAT-####'),
            'status' => fake()->randomElement(OperationalStatus::cases()),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
