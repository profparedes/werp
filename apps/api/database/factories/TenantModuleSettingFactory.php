<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantModuleSetting>
 */
class TenantModuleSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'module_key' => 'operational',
            'is_enabled' => true,
            'hidden_columns' => [],
        ];
    }
}
