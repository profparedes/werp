<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RqsStatus;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DomainFactoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_default_domain_factories_create_valid_records(): void
    {
        $models = [
            Company::class,
            Project::class,
            Welder::class,
            Inspector::class,
            Equipment::class,
            Consumable::class,
            Rqs::class,
            Rqps::class,
            Eps::class,
            Ieis::class,
            Joint::class,
            Inspection::class,
        ];

        foreach ($models as $modelClass) {
            $record = $modelClass::factory()->create();

            $this->assertTrue($record->exists, "Factory de {$modelClass} não criou o registro.");
            $this->assertTrue(Str::isUuid($record->id), "Factory de {$modelClass} não gerou UUID.");
            $this->assertNotNull($record->tenant_id, "Factory de {$modelClass} não definiu tenant_id.");
        }

        $inspection = Inspection::factory()->create();
        $inspection->load(['joint.project.company', 'joint.rqs', 'joint.eps.rqps', 'joint.consumable', 'joint.equipment', 'inspector']);
        $joint = $inspection->joint;
        $eps = $joint->eps;

        $this->assertNotNull($joint->project->company);
        $this->assertNotNull($joint->rqs);
        $this->assertSame($inspection->tenant_id, $joint->tenant_id);
        $this->assertSame($inspection->tenant_id, $inspection->inspector->tenant_id);
        $this->assertSame($inspection->tenant_id, $joint->project->tenant_id);
        $this->assertSame($inspection->tenant_id, $joint->project->company->tenant_id);
        $this->assertSame($inspection->tenant_id, $joint->rqs->tenant_id);
        $this->assertSame($inspection->tenant_id, $eps->tenant_id);
        $this->assertSame($inspection->tenant_id, $eps->rqps->tenant_id);

        if ($joint->consumable !== null) {
            $this->assertSame($inspection->tenant_id, $joint->consumable->tenant_id);
        }

        if ($joint->equipment !== null) {
            $this->assertSame($inspection->tenant_id, $joint->equipment->tenant_id);
        }

        $rqs = Rqs::factory()->create();
        $this->assertNotNull($rqs->tenant_id);
        $this->assertNotNull($rqs->welder_name);
        $this->assertNotNull($rqs->sinete);

        $ieis = Ieis::factory()->create();
        $this->assertSame($ieis->tenant_id, $ieis->eps->tenant_id);
        $this->assertSame($ieis->tenant_id, $ieis->project->tenant_id);
        $this->assertSame($ieis->tenant_id, $ieis->eps->rqps->tenant_id);
    }

    public function test_domain_factories_can_build_an_explicit_tenant_chain(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $company = Company::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
        ]);
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $equipment = Equipment::factory()->create(['tenant_id' => $tenant->id]);
        $consumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
            'status' => RqsStatus::Expired,
        ]);
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
        ]);
        $ieis = Ieis::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
        ]);
        $joint = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'welder_id' => $welder->id,
            'eps_id' => $eps->id,
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
        ]);
        $inspection = Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
        ]);

        foreach ([
            $company, $project, $welder, $inspector, $equipment, $consumable,
            $rqs, $rqps, $eps, $ieis, $joint, $inspection,
        ] as $record) {
            $this->assertSame($tenant->id, $record->tenant_id);
        }

        $this->assertSame(RqsStatus::Expired, $rqs->fresh()?->status);
        $this->assertTrue($joint->project->is($project));
        $this->assertTrue($joint->welder->is($welder));
        $this->assertTrue($joint->rqs?->is($rqs));
        $this->assertTrue($joint->eps->is($eps));
        $this->assertTrue($inspection->joint->is($joint));
        $this->assertTrue($inspection->inspector->is($inspector));
        $this->assertTrue($ieis->project->is($project));
    }
}
