<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ConsumableStatus;
use App\Enums\EquipmentStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectorStatus;
use App\Enums\JointStatus;
use App\Enums\RqsStatus;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Operational;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Catalog\ModuleKey;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_database_seeder_creates_coherent_demo_dataset_with_all_profiles_and_active_modules(): void
    {
        $this->seed(DatabaseSeeder::class);

        $tenant = Tenant::query()->find(DemoTenantSeeder::TENANT_ID);
        $this->assertNotNull($tenant);
        $this->assertSame(DemoTenantSeeder::TENANT_NAME, $tenant->name);
        $this->assertSame('mvp', $tenant->plan);
        $this->assertSame(1, Tenant::query()->count());

        $users = User::query()->where('tenant_id', $tenant->id)->get()->keyBy('email');
        $this->assertCount(4, $users);

        foreach (DemoTenantSeeder::USERS as $expected) {
            $user = $users->get($expected['email']);
            $this->assertNotNull($user);
            $this->assertSame($expected['name'], $user->name);
            $this->assertSame($expected['role'], $user->role);
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check(DemoTenantSeeder::DEMO_PASSWORD, $user->password));
        }

        $this->assertSame(12, TenantModuleSetting::query()->where('tenant_id', $tenant->id)->count());
        foreach (ModuleKey::values() as $moduleKey) {
            $this->assertDatabaseHas('tenant_module_settings', [
                'tenant_id' => $tenant->id,
                'module_key' => $moduleKey,
                'is_enabled' => true,
            ]);
        }

        $expectedCounts = [
            'companies' => 5,
            'projects' => 4,
            'operational' => 5,
            'inspectors' => 5,
            'equipments' => 6,
            'consumables' => 6,
            'rqs' => 5,
            'rqps' => 4,
            'eps' => 4,
            'ieis' => 7,
            'joints' => 13,
            'inspections' => 15,
        ];

        foreach ($expectedCounts as $table => $count) {
            $this->assertSame($count, DB::table($table)->where('tenant_id', $tenant->id)->count(), "Contagem inesperada em {$table}.");
            $this->assertSame(0, DB::table($table)->where('tenant_id', '!=', $tenant->id)->count(), "Vazamento de tenant em {$table}.");
        }

        $today = Carbon::today();

        $operational = Operational::query()->where('tenant_id', $tenant->id)->get();
        $this->assertCount(5, $operational);
        $this->assertCount(5, $operational->pluck('function')->unique());

        $rqs = Rqs::query()->get();
        $expectedRqsIdentity = [
            'CES-01' => 'Carlos Eduardo Silva',
            'JAF-02' => 'José Antônio Ferreira',
            'RNC-03' => 'Rafaela Nunes Costa',
            'MPO-04' => 'Marcos Paulo Oliveira',
            'LBR-05' => 'Luciana Batista Rocha',
        ];
        $this->assertCount(5, $rqs);
        foreach ($rqs as $rqsRecord) {
            $this->assertArrayHasKey($rqsRecord->sinete, $expectedRqsIdentity);
            $this->assertSame($expectedRqsIdentity[$rqsRecord->sinete], $rqsRecord->welder_name);
        }
        $this->assertTrue($rqs->contains(
            static fn (Rqs $rqs): bool => $rqs->status === RqsStatus::Active
                && $rqs->expiration_date !== null
                && $rqs->expiration_date->between($today, $today->copy()->addDays(30))
        ));
        $this->assertTrue($rqs->contains(
            static fn (Rqs $rqs): bool => $rqs->status === RqsStatus::Expired
                && $rqs->expiration_date !== null
                && $rqs->expiration_date->lt($today)
        ));

        $this->assertTrue(Inspector::query()->where('status', InspectorStatus::Expired->value)->exists());
        $this->assertTrue(Inspector::query()->where('status', InspectorStatus::Active->value)->whereDate('expiration_date', '<=', $today->copy()->addDays(30))->exists());
        $this->assertTrue(Equipment::query()->where('status', EquipmentStatus::Maintenance->value)->whereDate('calibration_expiration_date', '<', $today)->exists());
        $this->assertTrue(Equipment::query()->where('status', EquipmentStatus::Active->value)->whereDate('calibration_expiration_date', '<=', $today->copy()->addDays(60))->exists());
        $this->assertTrue(Consumable::query()->where('status', ConsumableStatus::Expired->value)->whereDate('expiration_date', '<', $today)->exists());
        $this->assertTrue(Consumable::query()->where('status', ConsumableStatus::Available->value)->whereDate('expiration_date', '<=', $today->copy()->addDays(30))->exists());

        foreach (Project::query()->with('company')->get() as $project) {
            $this->assertNotNull($project->company);
            $this->assertSame($tenant->id, $project->company->tenant_id);
            if ($project->start_date !== null && $project->end_date !== null) {
                $this->assertTrue($project->end_date->gte($project->start_date));
            }
        }

        $jointStatuses = [];
        foreach (Joint::query()->with(['project', 'rqs', 'eps', 'consumable', 'equipment'])->get() as $joint) {
            $this->assertSame($tenant->id, $joint->tenant_id);
            $this->assertSame($tenant->id, $joint->project->tenant_id);
            $this->assertSame($tenant->id, $joint->eps->tenant_id);
            $this->assertNotNull($joint->rqs_id);
            $this->assertNotNull($joint->rqs);
            $this->assertSame($tenant->id, $joint->rqs->tenant_id);
            $this->assertNotEmpty($joint->rqs->welder_name);
            $this->assertNotEmpty($joint->rqs->sinete);

            if ($joint->consumable !== null) {
                $this->assertSame($tenant->id, $joint->consumable->tenant_id);
            }

            if ($joint->equipment !== null) {
                $this->assertSame($tenant->id, $joint->equipment->tenant_id);
            }

            $this->assertTrue(
                Ieis::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('project_id', $joint->project_id)
                    ->where('eps_id', $joint->eps_id)
                    ->exists(),
                "A junta {$joint->code} deve usar uma EPS com IEIS para o mesmo projeto."
            );

            if ($joint->weld_date !== null && $joint->inspection_date !== null) {
                $this->assertTrue($joint->inspection_date->gte($joint->weld_date));
            }

            if ($joint->weld_date !== null) {
                $this->assertTrue(
                    Rqs::query()
                        ->where('tenant_id', $tenant->id)
                        ->whereKey($joint->rqs_id)
                        ->where('welder_name', $joint->rqs->welder_name)
                        ->where('sinete', $joint->rqs->sinete)
                        ->where('process', $joint->eps->process)
                        ->where('status', RqsStatus::Active->value)
                        ->whereDate('issue_date', '<=', $joint->weld_date)
                        ->whereDate('expiration_date', '>=', $joint->weld_date)
                        ->exists(),
                    "A RQS da junta {$joint->code} deve estar ativa, ser do mesmo soldador/sinete/processo e cobrir a data de solda."
                );
            }

            $jointStatuses[] = $joint->status;
        }

        foreach (JointStatus::cases() as $status) {
            $this->assertContains($status, $jointStatuses);
        }

        $inspectionResults = [];
        foreach (Inspection::query()->with(['joint', 'inspector'])->get() as $inspection) {
            $this->assertSame($tenant->id, $inspection->tenant_id);
            $this->assertSame($tenant->id, $inspection->joint->tenant_id);
            $this->assertSame($tenant->id, $inspection->inspector->tenant_id);
            $this->assertSame($inspection->type, $inspection->inspector->modality);
            $this->assertTrue($inspection->inspection_date->lte($inspection->inspector->expiration_date));

            if ($inspection->joint->weld_date !== null) {
                $this->assertTrue($inspection->inspection_date->gte($inspection->joint->weld_date));
            }

            if ($inspection->result === InspectionResult::Rejected) {
                $this->assertSame(JointStatus::Rejected, $inspection->joint->status);
            }

            if ($inspection->result === InspectionResult::Pending) {
                $this->assertSame(JointStatus::Welded, $inspection->joint->status);
            }

            $inspectionResults[] = $inspection->result;
        }

        foreach ([InspectionResult::Approved, InspectionResult::Rejected, InspectionResult::Pending] as $result) {
            $this->assertContains($result, $inspectionResults);
        }

        $this->assertSame(
            'Soldagem TIG de tubulação em aço inoxidável austenítico',
            Rqps::query()->where('code', 'RQPS-2026-001')->value('title')
        );
    }

    public function test_demo_seed_uses_only_fictitious_contact_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $emails = User::query()->pluck('email')
            ->merge(Company::query()->whereNotNull('email')->pluck('email'));

        $this->assertNotEmpty($emails);
        foreach ($emails as $email) {
            $this->assertStringEndsWith('.example', strtolower((string) $email), "E-mail demo não usa domínio reservado: {$email}");
        }

        $documents = Company::query()->whereNotNull('document')->pluck('document');
        $this->assertCount(5, $documents);
        foreach ($documents as $document) {
            $this->assertMatchesRegularExpression('/^\d{2}\.\d{3}\.\d{3}\/0001-\d{2}$/', (string) $document);
        }

        $tenantCnpj = Tenant::query()->findOrFail(DemoTenantSeeder::TENANT_ID)->cnpj;
        $this->assertMatchesRegularExpression('/^\d{2}\.\d{3}\.\d{3}\/0001-\d{2}$/', (string) $tenantCnpj);
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $tables = [
            'tenants',
            'users',
            'tenant_module_settings',
            'companies',
            'projects',
            'operational',
            'inspectors',
            'equipments',
            'consumables',
            'rqs',
            'rqps',
            'eps',
            'ieis',
            'joints',
            'inspections',
        ];

        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }

        $this->seed(DatabaseSeeder::class);

        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->count(), "Seed não foi idempotente em {$table}.");
        }

        $this->assertSame(1, $before['tenants']);
        $this->assertSame(4, $before['users']);
        $this->assertSame(12, $before['tenant_module_settings']);
    }

    public function test_demo_seeder_uses_tenant_context_and_does_not_leak_between_tenants(): void
    {
        $otherTenant = Tenant::factory()->create(['name' => 'Outro Tenant']);
        $context = app(TenantContext::class);
        $context->set($otherTenant->id);

        Company::query()->create(['name' => 'Empresa do Outro Tenant']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($otherTenant->id, $context->id());
        $this->assertSame(1, Company::query()->count());
        $this->assertSame('Empresa do Outro Tenant', Company::query()->firstOrFail()->name);

        $context->clear();

        $this->assertSame(1, Company::query()->where('tenant_id', $otherTenant->id)->count());
        $this->assertSame(5, Company::query()->where('tenant_id', DemoTenantSeeder::TENANT_ID)->count());
    }

    public function test_demo_admin_can_login_through_auth_endpoint(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@soldaforte.example',
            'password' => DemoTenantSeeder::DEMO_PASSWORD,
            'device_name' => 'phpunit',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.email', 'admin@soldaforte.example')
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.tenant.id', DemoTenantSeeder::TENANT_ID)
            ->assertJsonPath('data.tenant.name', DemoTenantSeeder::TENANT_NAME);

        $token = $response->json('data.token');
        $this->assertIsString($token);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.tenant.name', DemoTenantSeeder::TENANT_NAME);
    }

    public function test_seed_demo_command_seeds_and_fresh_reset_preserves_other_tenants(): void
    {
        $this->artisan('werp:seed-demo')->assertSuccessful();

        $this->assertSame(5, DB::table('companies')->where('tenant_id', DemoTenantSeeder::TENANT_ID)->count());
        $this->assertDatabaseHas('tenants', ['id' => DemoTenantSeeder::TENANT_ID, 'name' => DemoTenantSeeder::TENANT_NAME]);

        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function (): void {
            Company::query()->create(['name' => 'Empresa Extra Temporária']);
        });

        $this->assertSame(6, DB::table('companies')->where('tenant_id', DemoTenantSeeder::TENANT_ID)->count());

        $otherTenant = Tenant::factory()->create(['name' => 'Outro Tenant Preservado']);
        $otherCompany = Company::query()->create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Empresa Preservada',
        ]);

        $this->artisan('werp:seed-demo', ['--fresh' => true])->assertSuccessful();

        $this->assertSame(5, DB::table('companies')->where('tenant_id', DemoTenantSeeder::TENANT_ID)->count());
        $this->assertDatabaseMissing('companies', ['name' => 'Empresa Extra Temporária']);
        $this->assertDatabaseHas('companies', ['id' => $otherCompany->id, 'tenant_id' => $otherTenant->id]);
        $this->assertDatabaseHas('tenants', ['id' => $otherTenant->id]);
        $this->assertSame(15, DB::table('inspections')->where('tenant_id', DemoTenantSeeder::TENANT_ID)->count());
    }
}
