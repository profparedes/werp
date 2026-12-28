<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OperationalStatus;
use App\Models\Operational;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_operational_model_uses_uuid_defaults_cast_soft_delete_and_tenant_relations(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $operational = Operational::create([
            'name' => 'Carlos Operador',
            'function' => 'Esmerilhador',
        ]);

        $this->assertTrue(Str::isUuid($operational->id));
        $this->assertFalse($operational->incrementing);

        $operational->refresh();

        $this->assertSame($tenant->id, $operational->tenant_id);
        $this->assertSame(OperationalStatus::Active, $operational->status);
        $this->assertNull($operational->registration_code);
        $this->assertNull($operational->notes);
        $this->assertTrue($operational->tenant->is($tenant));
        $this->assertTrue($tenant->operational()->first()?->is($operational));

        $operational->delete();
        $this->assertSoftDeleted('operational', ['id' => $operational->id]);
        $this->assertSame(0, Operational::query()->count());
        $this->assertSame(1, Operational::withTrashed()->count());
    }

    public function test_operational_factory_and_status_enum_generate_coherent_records(): void
    {
        $tenant = Tenant::factory()->create();

        $operational = Operational::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => OperationalStatus::Suspended,
        ]);

        $this->assertTrue(Str::isUuid($operational->id));
        $this->assertSame($tenant->id, $operational->tenant_id);
        $this->assertSame(OperationalStatus::Suspended, $operational->status);
        $this->assertNotEmpty($operational->name);
        $this->assertNotEmpty($operational->function);
        $this->assertSame(['active', 'inactive', 'suspended'], OperationalStatus::values());
    }

    public function test_operational_status_check_constraint_rejects_invalid_values(): void
    {
        $tenant = Tenant::factory()->create();

        foreach (['active', 'inactive', 'suspended'] as $status) {
            DB::table('operational')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => "Operacional {$status}",
                'function' => 'Montador',
                'status' => $status,
            ]);
        }

        try {
            DB::table('operational')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => 'Operacional inválido',
                'function' => 'Montador',
                'status' => 'terminated',
            ]);
            $this->fail('Era esperado que a constraint de status de operational rejeitasse o valor inválido.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_operational_is_isolated_by_tenant_context_and_removed_by_tenant_cascade(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $context = app(TenantContext::class);

        $context->set($tenantA->id);
        $operationalA = Operational::factory()->create(['tenant_id' => $tenantA->id]);

        $context->set($tenantB->id);
        $operationalB = Operational::factory()->create(['tenant_id' => $tenantB->id]);
        $this->assertSame(1, Operational::query()->count());
        $this->assertTrue(Operational::query()->firstOrFail()->is($operationalB));

        $context->set($tenantA->id);
        $this->assertSame(1, Operational::query()->count());
        $this->assertTrue(Operational::query()->firstOrFail()->is($operationalA));

        $context->clear();
        $tenantA->delete();

        $this->assertSame(0, DB::table('operational')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, DB::table('operational')->where('tenant_id', $tenantB->id)->count());
    }

    public function test_runtime_role_grants_include_operational_and_exclude_legacy_welders(): void
    {
        $script = (string) file_get_contents(database_path('sql/setup_runtime_role.sql'));

        $this->assertMatchesRegularExpression('/^\s*operational,\s*$/m', $script);
        $this->assertDoesNotMatchRegularExpression('/^\s*welders,\s*$/m', $script);
    }
}
