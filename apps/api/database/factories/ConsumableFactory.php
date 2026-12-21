<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Models\Consumable;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consumable>
 */
class ConsumableFactory extends Factory
{
    protected $model = Consumable::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->randomElement([
                'Eletrodo Revestido E7018',
                'Arame MIG ER70S-6',
                'Vareta TIG ER308L',
                'Gás de Proteção Argônio',
            ]).' '.fake()->numerify('##'),
            'type' => fake()->randomElement(ConsumableType::cases()),
            'aws_classification' => fake()->randomElement(['E7018', 'ER70S-6', 'ER308L', 'E6013']),
            'batch_number' => strtoupper(fake()->unique()->bothify('LOTE-####??')),
            'certificate_number' => strtoupper(fake()->unique()->bothify('CERT-####??')),
            'expiration_date' => now()->addMonths(fake()->numberBetween(1, 18))->toDateString(),
            'status' => ConsumableStatus::Available,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
