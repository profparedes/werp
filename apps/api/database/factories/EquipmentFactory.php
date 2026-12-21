<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Models\Equipment;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $lastCalibration = now()->subMonths(fake()->numberBetween(2, 10));

        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->randomElement([
                'Máquina de Solda TIG',
                'Máquina de Solda MIG/MAG',
                'Estufa de Eletrodos',
                'Calibrador de Manômetros',
            ]).' '.fake()->numerify('##'),
            'type' => fake()->randomElement(EquipmentType::cases()),
            'serial_number' => strtoupper(fake()->unique()->bothify('SN-####-??')),
            'manufacturer' => fake()->optional()->company(),
            'model' => fake()->optional()->bothify('Modelo-###'),
            'last_calibration_date' => $lastCalibration->toDateString(),
            'calibration_expiration_date' => $lastCalibration->copy()->addYear()->toDateString(),
            'status' => fake()->randomElement(EquipmentStatus::cases()),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
