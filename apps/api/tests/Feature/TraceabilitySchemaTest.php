<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ConsumableType;
use App\Enums\EquipmentType;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TraceabilitySchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_traceability_models_use_uuid_tenant_context_casts_dates_and_relationships(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $project = Project::create([
            'code' => 'OS-200/2026',
            'name' => 'Montagem da linha 3',
        ]);

        $rqps = Rqps::create([
            'code' => 'RQPS-200/2026',
            'title' => 'RQPS TIG',
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-02-01',
        ]);

        $eps = Eps::create([
            'rqps_id' => $rqps->id,
            'code' => 'EPS-200/2026',
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Tig,
        ]);

        $consumable = Consumable::create([
            'name' => 'Eletrodo E7018',
            'type' => ConsumableType::Electrode,
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-200',
        ]);

        $equipment = Equipment::create([
            'name' => 'Máquina TIG 02',
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => 'SN-200',
        ]);

        $inspector = Inspector::create([
            'name' => 'Ana Inspetora',
            'certification_level' => InspectorCertificationLevel::Level2,
            'modality' => InspectionType::Rx,
            'expiration_date' => '2027-12-31',
        ]);

        $rqs = Rqs::create([
            'code' => 'RQS-200/2026',
            'welder_name' => 'Carlos Soldador',
            'sinete' => 'CS01',
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-02-01',
            'expiration_date' => '2027-02-01',
        ]);

        $joint = Joint::create([
            'project_id' => $project->id,
            'code' => 'J-001/2026',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'joint_type' => JointType::Butt,
            'position' => WeldingPosition::G3,
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
            'weld_date' => '2026-04-01',
            'inspection_date' => '2026-04-02',
            'status' => JointStatus::Welded,
            'notes' => 'Junta de topo com bisel V',
        ]);

        $inspection = Inspection::create([
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => InspectionType::Rx,
            'code' => 'LAU-001/2026',
            'inspection_date' => '2026-04-02',
            'result' => InspectionResult::Approved,
            'notes' => 'Laudo aprovado sem indicações',
        ]);

        foreach ([$joint, $inspection] as $model) {
            $this->assertTrue(Str::isUuid($model->id));
            $this->assertFalse($model->incrementing);
            $this->assertSame($tenant->id, $model->tenant_id);
            $this->assertTrue($model->tenant->is($tenant));
        }

        $joint->refresh();
        $inspection->refresh();

        $this->assertSame(JointType::Butt, $joint->joint_type);
        $this->assertSame(WeldingPosition::G3, $joint->position);
        $this->assertSame(JointStatus::Welded, $joint->status);
        $this->assertInstanceOf(Carbon::class, $joint->weld_date);
        $this->assertSame('2026-04-01', $joint->weld_date->toDateString());
        $this->assertSame('2026-04-02', $joint->inspection_date->toDateString());

        $this->assertSame(InspectionType::Rx, $inspection->type);
        $this->assertSame(InspectionResult::Approved, $inspection->result);
        $this->assertInstanceOf(Carbon::class, $inspection->inspection_date);
        $this->assertSame('2026-04-02', $inspection->inspection_date->toDateString());

        $this->assertTrue($joint->project->is($project));
        $this->assertTrue($joint->rqs->is($rqs));
        $this->assertTrue($joint->eps->is($eps));
        $this->assertTrue($joint->consumable?->is($consumable));
        $this->assertTrue($joint->equipment?->is($equipment));
        $this->assertCount(1, $joint->inspections()->get());
        $this->assertTrue($joint->inspections()->first()?->is($inspection));

        $this->assertTrue($inspection->joint->is($joint));
        $this->assertTrue($inspection->inspector->is($inspector));

        $this->assertCount(1, $project->joints()->get());
        $this->assertCount(1, $rqs->joints()->get());
        $this->assertCount(1, $eps->joints()->get());
        $this->assertCount(1, $consumable->joints()->get());
        $this->assertCount(1, $equipment->joints()->get());
        $this->assertCount(1, $inspector->inspections()->get());

        $this->assertCount(1, $tenant->joints()->get());
        $this->assertCount(1, $tenant->inspections()->get());

        $this->assertDatabaseHas('joints', [
            'id' => $joint->id,
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
        ]);
        $this->assertDatabaseHas('inspections', [
            'id' => $inspection->id,
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
        ]);
    }

    public function test_traceability_models_apply_expected_defaults_and_optional_fields(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $chain = $this->createTraceabilityChain($tenant, 'DEF');

        $joint = Joint::create([
            'project_id' => $chain['project']->id,
            'code' => 'J-MIN',
            'rqs_id' => $chain['rqs']->id,
            'eps_id' => $chain['eps']->id,
        ])->refresh();

        $inspection = Inspection::create([
            'joint_id' => $joint->id,
            'inspector_id' => $chain['inspector']->id,
            'type' => InspectionType::Evs,
            'code' => 'LAU-MIN',
            'inspection_date' => '2026-05-01',
            'result' => InspectionResult::Pending,
        ])->refresh();

        $this->assertSame(JointStatus::Pending, $joint->status);
        $this->assertNull($joint->joint_type);
        $this->assertNull($joint->position);
        $this->assertNull($joint->consumable_id);
        $this->assertNull($joint->equipment_id);
        $this->assertNull($joint->weld_date);
        $this->assertNull($joint->inspection_date);
        $this->assertNull($joint->notes);

        $this->assertSame(InspectionType::Evs, $inspection->type);
        $this->assertSame(InspectionResult::Pending, $inspection->result);
        $this->assertNull($inspection->notes);
    }

    public function test_global_scope_and_soft_delete_isolate_traceability_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $chainA = $this->createTraceabilityChain($tenantA, 'A');
        $chainB = $this->createTraceabilityChain($tenantB, 'B');

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        $models = [
            Joint::class => [$chainA['joint'], $chainB['joint']],
            Inspection::class => [$chainA['inspection'], $chainB['inspection']],
        ];

        foreach ($models as $class => [$own, $other]) {
            $this->assertSame(1, $class::query()->count());
            $this->assertTrue($class::query()->firstOrFail()->is($own));
            $this->assertFalse($class::query()->whereKey($other->id)->exists());

            $own->delete();

            $this->assertSoftDeleted($own->getTable(), ['id' => $own->id]);
            $this->assertSame(0, $class::query()->count());
            $this->assertSame(1, $class::withTrashed()->count());
        }

        $context->clear();

        foreach ($models as $class => [$own, $other]) {
            $this->assertSame(1, $class::query()->count());
            $this->assertSame(2, $class::withTrashed()->count());
        }
    }

    public function test_unique_constraints_are_scoped_by_tenant_and_project(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $chainA = $this->createTraceabilityChain($tenantA, 'A');
        $chainB = $this->createTraceabilityChain($tenantB, 'A');

        $otherProjectA = Project::create([
            'tenant_id' => $tenantA->id,
            'code' => 'OS-A2',
            'name' => 'Outro projeto A',
        ]);

        $sameCodeOtherProject = Joint::create([
            'tenant_id' => $tenantA->id,
            'project_id' => $otherProjectA->id,
            'code' => $chainA['joint']->code,
            'rqs_id' => $chainA['rqs']->id,
            'eps_id' => $chainA['eps']->id,
        ]);

        $this->assertTrue($sameCodeOtherProject->exists);

        $this->assertTrue($chainB['joint']->project_id !== $chainA['joint']->project_id);

        $duplicates = [
            fn () => Joint::create([
                'tenant_id' => $tenantA->id,
                'project_id' => $chainA['project']->id,
                'code' => $chainA['joint']->code,
                'rqs_id' => $chainA['rqs']->id,
                'eps_id' => $chainA['eps']->id,
            ]),
            fn () => Inspection::create([
                'tenant_id' => $tenantA->id,
                'joint_id' => $chainA['joint']->id,
                'inspector_id' => $chainA['inspector']->id,
                'type' => InspectionType::Rx,
                'code' => $chainA['inspection']->code,
                'inspection_date' => '2026-06-01',
                'result' => InspectionResult::Approved,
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

    public function test_check_constraints_reject_invalid_traceability_values(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createTraceabilityChain($tenant, 'CHK');

        $cases = [
            'joint_type' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'project_id' => $chain['project']->id,
                'code' => 'J-INV-1',
                'rqs_id' => $chain['rqs']->id,
                'eps_id' => $chain['eps']->id,
                'joint_type' => 'zigzag',
            ],
            'joint_position' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'project_id' => $chain['project']->id,
                'code' => 'J-INV-2',
                'rqs_id' => $chain['rqs']->id,
                'eps_id' => $chain['eps']->id,
                'position' => '7g',
            ],
            'joint_status' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'project_id' => $chain['project']->id,
                'code' => 'J-INV-3',
                'rqs_id' => $chain['rqs']->id,
                'eps_id' => $chain['eps']->id,
                'status' => 'done',
            ],
            'inspection_type' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'joint_id' => $chain['joint']->id,
                'inspector_id' => $chain['inspector']->id,
                'type' => 'ut',
                'code' => 'LAU-INV-1',
                'inspection_date' => '2026-06-01',
                'result' => 'approved',
            ],
            'inspection_result' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'joint_id' => $chain['joint']->id,
                'inspector_id' => $chain['inspector']->id,
                'type' => 'evs',
                'code' => 'LAU-INV-2',
                'inspection_date' => '2026-06-01',
                'result' => 'invalid',
            ],
        ];

        foreach ($cases as $case => $row) {
            $table = str_starts_with($case, 'joint_') ? 'joints' : 'inspections';

            try {
                DB::table($table)->insert($row);
                $this->fail("Era esperado que a constraint de {$table} rejeitasse o valor inválido.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_foreign_keys_restrict_required_parents_clear_optional_links_and_tenant_cascade_removes_traceability(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createTraceabilityChain($tenant, 'FK');

        $this->assertDeletionBlocked(fn () => $chain['project']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['eps']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['inspector']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['joint']->forceDelete());

        $chain['consumable']->forceDelete();
        $chain['equipment']->forceDelete();

        $joint = $chain['joint']->fresh();
        $this->assertNotNull($joint);
        $this->assertNull($joint->consumable_id);
        $this->assertNull($joint->equipment_id);
        $this->assertTrue($joint->consumable === null || ! $joint->consumable->exists);

        $chain['inspection']->forceDelete();
        $chain['joint']->forceDelete();

        $this->assertSame(0, Joint::withTrashed()->count());
        $this->assertSame(0, Inspection::withTrashed()->count());

        $cascadeTenant = Tenant::factory()->create();
        $this->createTraceabilityChain($cascadeTenant, 'CASCADE');

        $cascadeTenant->delete();

        foreach (['joints', 'inspections'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    /**
     * @return array{
     *     project: Project,
     *     rqs: Rqs,
     *     rqps: Rqps,
     *     eps: Eps,
     *     consumable: Consumable,
     *     equipment: Equipment,
     *     inspector: Inspector,
     *     joint: Joint,
     *     inspection: Inspection
     * }
     */
    private function createTraceabilityChain(Tenant $tenant, string $suffix): array
    {
        $project = Project::create([
            'tenant_id' => $tenant->id,
            'code' => "OS-T-{$suffix}",
            'name' => "Projeto {$suffix}",
        ]);

        $rqs = Rqs::create([
            'tenant_id' => $tenant->id,
            'code' => "RQS-T-{$suffix}",
            'welder_name' => "Soldador {$suffix}",
            'sinete' => "SIN-T-{$suffix}",
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-02-01',
            'expiration_date' => '2027-02-01',
        ]);

        $rqps = Rqps::create([
            'tenant_id' => $tenant->id,
            'code' => "RQPS-T-{$suffix}",
            'title' => "RQPS {$suffix}",
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-01-01',
        ]);

        $eps = Eps::create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
            'code' => "EPS-T-{$suffix}",
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Tig,
        ]);

        $consumable = Consumable::create([
            'tenant_id' => $tenant->id,
            'name' => "Consumível {$suffix}",
            'type' => ConsumableType::Electrode,
        ]);

        $equipment = Equipment::create([
            'tenant_id' => $tenant->id,
            'name' => "Equipamento {$suffix}",
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => "SN-T-{$suffix}",
        ]);

        $inspector = Inspector::create([
            'tenant_id' => $tenant->id,
            'name' => "Inspetor {$suffix}",
            'certification_level' => InspectorCertificationLevel::Level2,
            'expiration_date' => '2027-12-31',
        ]);

        $joint = Joint::create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'code' => "J-{$suffix}",
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'joint_type' => JointType::Butt,
            'position' => WeldingPosition::G3,
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
            'weld_date' => '2026-04-01',
            'inspection_date' => '2026-04-02',
            'status' => JointStatus::Welded,
        ]);

        $inspection = Inspection::create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => InspectionType::Rx,
            'code' => "LAU-{$suffix}",
            'inspection_date' => '2026-04-02',
            'result' => InspectionResult::Approved,
        ]);

        return compact('project', 'rqs', 'rqps', 'eps', 'consumable', 'equipment', 'inspector', 'joint', 'inspection');
    }

    private function assertDeletionBlocked(callable $delete): void
    {
        try {
            $delete();
            $this->fail('Era esperado que a FK RESTRICT bloqueasse a exclusão do registro pai.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
