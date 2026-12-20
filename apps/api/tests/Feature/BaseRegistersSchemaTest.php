<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CompanyType;
use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Enums\ProjectStatus;
use App\Enums\WelderStatus;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BaseRegistersSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_base_models_use_uuid_tenant_context_casts_dates_and_relationships(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $company = Company::create([
            'type' => CompanyType::Supplier,
            'name' => 'Aço Forte Ltda',
            'document' => '12.345.678/0001-90',
            'contact_name' => 'Carlos',
            'email' => 'contato@acoforte.example',
            'phone' => '+55 11 99999-0000',
            'address' => 'Rua das Indústrias, 100',
            'notes' => 'Fornecedor homologado',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'OS-001/2026',
            'name' => 'Montagem da linha 1',
            'status' => ProjectStatus::InProgress,
            'start_date' => '2026-01-15',
            'end_date' => '2026-03-20',
            'description' => 'Escopo principal',
            'notes' => 'Urgente',
        ]);

        $welder = Welder::create([
            'name' => 'João Soldador',
            'sinete' => 'JS01',
            'registration_code' => 'MAT-001',
            'status' => WelderStatus::Active,
            'notes' => 'Qualificado ASME IX',
        ]);

        $inspector = Inspector::create([
            'name' => 'Maria Inspetora',
            'certification_level' => InspectorCertificationLevel::Level2,
            'modality' => InspectionType::Us,
            'registration_code' => 'CERT-123',
            'expiration_date' => '2027-06-30',
            'status' => InspectorStatus::Active,
            'notes' => 'ENSAIO US',
        ]);

        $equipment = Equipment::create([
            'name' => 'Máquina MIG 01',
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => 'SN-0001',
            'manufacturer' => 'Fabricante X',
            'model' => 'Modelo Y',
            'last_calibration_date' => '2026-02-01',
            'calibration_expiration_date' => '2027-02-01',
            'status' => EquipmentStatus::Active,
            'notes' => 'Calibrada',
        ]);

        $consumable = Consumable::create([
            'name' => 'Eletrodo E7018',
            'type' => ConsumableType::Electrode,
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-01',
            'certificate_number' => 'CERT-01',
            'expiration_date' => '2027-12-31',
            'status' => ConsumableStatus::Available,
            'notes' => 'Armazenar em estufa',
        ]);

        foreach ([$company, $project, $welder, $inspector, $equipment, $consumable] as $model) {
            $this->assertTrue(Str::isUuid($model->id));
            $this->assertFalse($model->incrementing);
            $this->assertSame($tenant->id, $model->tenant_id);
            $this->assertTrue($model->tenant->is($tenant));
        }

        $company->refresh();
        $project->refresh();
        $welder->refresh();
        $inspector->refresh();
        $equipment->refresh();
        $consumable->refresh();

        $this->assertSame(CompanyType::Supplier, $company->type);
        $this->assertSame(ProjectStatus::InProgress, $project->status);
        $this->assertInstanceOf(Carbon::class, $project->start_date);
        $this->assertSame('2026-01-15', $project->start_date->toDateString());
        $this->assertSame('2026-03-20', $project->end_date->toDateString());
        $this->assertSame(WelderStatus::Active, $welder->status);
        $this->assertSame(InspectorCertificationLevel::Level2, $inspector->certification_level);
        $this->assertSame(InspectionType::Us, $inspector->modality);
        $this->assertInstanceOf(Carbon::class, $inspector->expiration_date);
        $this->assertSame('2027-06-30', $inspector->expiration_date->toDateString());
        $this->assertSame(InspectorStatus::Active, $inspector->status);
        $this->assertSame(EquipmentType::WeldingMachine, $equipment->type);
        $this->assertInstanceOf(Carbon::class, $equipment->last_calibration_date);
        $this->assertSame('2026-02-01', $equipment->last_calibration_date->toDateString());
        $this->assertSame('2027-02-01', $equipment->calibration_expiration_date->toDateString());
        $this->assertSame(EquipmentStatus::Active, $equipment->status);
        $this->assertSame(ConsumableType::Electrode, $consumable->type);
        $this->assertInstanceOf(Carbon::class, $consumable->expiration_date);
        $this->assertSame('2027-12-31', $consumable->expiration_date->toDateString());
        $this->assertSame(ConsumableStatus::Available, $consumable->status);

        $this->assertTrue($project->company?->is($company));
        $this->assertCount(1, $company->projects()->get());
        $this->assertTrue($company->projects()->first()?->is($project));
        $this->assertCount(1, $tenant->companies()->get());
        $this->assertCount(1, $tenant->projects()->get());
        $this->assertCount(1, $tenant->welders()->get());
        $this->assertCount(1, $tenant->inspectors()->get());
        $this->assertCount(1, $tenant->equipments()->get());
        $this->assertCount(1, $tenant->consumables()->get());

        $this->assertDatabaseHas('companies', ['id' => $company->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'tenant_id' => $tenant->id, 'company_id' => $company->id]);
        $this->assertDatabaseHas('welders', ['id' => $welder->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('inspectors', ['id' => $inspector->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('equipments', ['id' => $equipment->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'tenant_id' => $tenant->id]);
    }

    public function test_base_models_apply_expected_defaults_and_optional_fields(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $company = Company::create(['name' => 'Empresa Padrão'])->refresh();
        $project = Project::create(['code' => 'OS-002', 'name' => 'Projeto Padrão'])->refresh();
        $welder = Welder::create(['name' => 'Soldador Padrão', 'sinete' => 'SP01'])->refresh();
        $inspector = Inspector::create([
            'name' => 'Inspetor Padrão',
            'certification_level' => InspectorCertificationLevel::Level1,
            'expiration_date' => '2027-01-01',
        ])->refresh();
        $equipment = Equipment::create([
            'name' => 'Equipamento Padrão',
            'type' => EquipmentType::Instrument,
            'serial_number' => 'SN-0002',
        ])->refresh();
        $consumable = Consumable::create([
            'name' => 'Gás de proteção',
            'type' => ConsumableType::Gas,
        ])->refresh();

        $this->assertSame(CompanyType::Customer, $company->type);
        $this->assertNull($company->document);
        $this->assertSame(ProjectStatus::Planned, $project->status);
        $this->assertNull($project->company_id);
        $this->assertNull($project->start_date);
        $this->assertSame(WelderStatus::Active, $welder->status);
        $this->assertNull($welder->registration_code);
        $this->assertSame(InspectorStatus::Active, $inspector->status);
        $this->assertNull($inspector->modality);
        $this->assertSame(EquipmentStatus::Active, $equipment->status);
        $this->assertNull($equipment->last_calibration_date);
        $this->assertSame(ConsumableStatus::Available, $consumable->status);
        $this->assertNull($consumable->expiration_date);
        $this->assertNull($consumable->aws_classification);
    }

    public function test_global_scope_and_soft_delete_isolate_base_models_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $welderA = Welder::create(['tenant_id' => $tenantA->id, 'name' => 'A', 'sinete' => 'S1']);
        $welderB = Welder::create(['tenant_id' => $tenantB->id, 'name' => 'B', 'sinete' => 'S1']);

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        $this->assertSame(1, Welder::query()->count());
        $this->assertTrue(Welder::query()->firstOrFail()->is($welderA));
        $this->assertFalse(Welder::query()->whereKey($welderB->id)->exists());

        $welderA->delete();

        $this->assertSoftDeleted('welders', ['id' => $welderA->id]);
        $this->assertSame(0, Welder::query()->count());
        $this->assertSame(1, Welder::withTrashed()->count());
        $this->assertSame(0, $tenantA->welders()->count());
        $this->assertSame(1, $tenantA->welders()->withTrashed()->count());

        $context->clear();

        $this->assertSame(1, Welder::query()->count());
        $this->assertSame(2, Welder::withTrashed()->count());
    }

    public function test_unique_constraints_are_scoped_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        Company::create(['tenant_id' => $tenantA->id, 'name' => 'Empresa A']);
        Project::create(['tenant_id' => $tenantA->id, 'code' => 'OS-001', 'name' => 'Projeto A']);
        Welder::create(['tenant_id' => $tenantA->id, 'name' => 'Soldador A', 'sinete' => 'SIN-1']);
        Equipment::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Equipamento A',
            'type' => EquipmentType::Oven,
            'serial_number' => 'SER-1',
        ]);

        Project::create(['tenant_id' => $tenantB->id, 'code' => 'OS-001', 'name' => 'Projeto B']);
        Welder::create(['tenant_id' => $tenantB->id, 'name' => 'Soldador B', 'sinete' => 'SIN-1']);
        Equipment::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Equipamento B',
            'type' => EquipmentType::Oven,
            'serial_number' => 'SER-1',
        ]);

        $duplicates = [
            fn () => Project::create(['tenant_id' => $tenantA->id, 'code' => 'OS-001', 'name' => 'Duplicado']),
            fn () => Welder::create(['tenant_id' => $tenantA->id, 'name' => 'Duplicado', 'sinete' => 'SIN-1']),
            fn () => Equipment::create([
                'tenant_id' => $tenantA->id,
                'name' => 'Duplicado',
                'type' => EquipmentType::Oven,
                'serial_number' => 'SER-1',
            ]),
        ];

        foreach ($duplicates as $createDuplicate) {
            try {
                $createDuplicate();
                $this->fail('Era esperada uma violação de unicidade por tenant.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_check_constraints_reject_invalid_domain_values(): void
    {
        $tenant = Tenant::factory()->create();

        $cases = [
            'companies' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'type' => 'invalid',
                'name' => 'Inválida',
            ],
            'projects' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'code' => 'OS-INV',
                'name' => 'Inválido',
                'status' => 'invalid',
            ],
            'welders' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => 'Inválido',
                'sinete' => 'INV',
                'status' => 'invalid',
            ],
            'inspectors' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => 'Inválido',
                'certification_level' => 'level_9',
                'expiration_date' => '2027-01-01',
            ],
            'equipments' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => 'Inválido',
                'type' => 'invalid',
                'serial_number' => 'INV',
            ],
            'consumables' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'name' => 'Inválido',
                'type' => 'invalid',
            ],
        ];

        foreach ($cases as $table => $row) {
            try {
                DB::table($table)->insert($row);
                $this->fail("Era esperado que a constraint de {$table} rejeitasse o valor inválido.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_deleting_company_sets_project_company_id_to_null_and_deleting_tenant_cascades(): void
    {
        $tenant = Tenant::factory()->create();
        $company = Company::create(['tenant_id' => $tenant->id, 'name' => 'Empresa']);
        $project = Project::create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'code' => 'OS-003',
            'name' => 'Projeto',
        ]);
        Welder::create(['tenant_id' => $tenant->id, 'name' => 'Soldador', 'sinete' => 'S1']);
        Inspector::create([
            'tenant_id' => $tenant->id,
            'name' => 'Inspetor',
            'certification_level' => InspectorCertificationLevel::Level3,
            'expiration_date' => '2027-01-01',
        ]);
        Equipment::create([
            'tenant_id' => $tenant->id,
            'name' => 'Equipamento',
            'type' => EquipmentType::Other,
            'serial_number' => 'SN-CASCADE',
        ]);
        Consumable::create([
            'tenant_id' => $tenant->id,
            'name' => 'Consumível',
            'type' => ConsumableType::Wire,
        ]);

        $company->forceDelete();

        $this->assertNull($project->fresh()?->company_id);

        $tenant->delete();

        foreach (['companies', 'projects', 'welders', 'inspectors', 'equipments', 'consumables'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
