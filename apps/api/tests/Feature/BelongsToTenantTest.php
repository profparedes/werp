<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BelongsToTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_global_scope_filters_records_by_current_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $userA = User::factory()->for($tenantA)->create();
        $userB = User::factory()->for($tenantB)->create();

        $context = app(TenantContext::class);

        $this->assertSame(2, User::query()->count());

        $context->set($tenantA->id);

        $this->assertSame(1, User::query()->count());
        $this->assertTrue(User::query()->firstOrFail()->is($userA));
        $this->assertFalse(User::query()->whereKey($userB->id)->exists());

        $context->set($tenantB->id);

        $this->assertSame(1, User::query()->count());
        $this->assertTrue(User::query()->firstOrFail()->is($userB));

        $context->clear();

        $this->assertSame(2, User::query()->count());
    }

    public function test_creating_models_fills_tenant_id_from_context(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);

        $context->set($tenant->id);

        $user = User::create([
            'name' => 'João Soldador',
            'email' => 'joao@example.com',
            'password' => 'secret-password',
            'role' => UserRole::Engineer,
        ]);

        $setting = TenantModuleSetting::create([
            'module_key' => 'operational',
        ]);

        $this->assertSame($tenant->id, $user->tenant_id);
        $this->assertSame($tenant->id, $setting->tenant_id);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'tenant_id' => $tenant->id,
        ]);
        $this->assertDatabaseHas('tenant_module_settings', [
            'tenant_id' => $tenant->id,
            'module_key' => 'operational',
        ]);
    }

    public function test_explicit_tenant_id_is_preserved_when_context_is_set(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $context = app(TenantContext::class);

        $context->set($tenantA->id);

        $user = User::factory()->for($tenantB)->create();

        $this->assertSame($tenantB->id, $user->tenant_id);
    }

    public function test_global_scope_can_be_bypassed_explicitly(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        User::factory()->for($tenantA)->create();
        User::factory()->for($tenantB)->create();

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(2, User::withoutGlobalScope('tenant')->count());
    }

    public function test_tenant_module_settings_are_scoped_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        TenantModuleSetting::factory()->for($tenantA)->create(['module_key' => 'operational']);
        TenantModuleSetting::factory()->for($tenantB)->create(['module_key' => 'operational']);

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        $settings = TenantModuleSetting::query()->get();

        $this->assertCount(1, $settings);
        $this->assertSame($tenantA->id, $settings->first()?->tenant_id);
    }
}
