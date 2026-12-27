<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RqsStatus;
use App\Enums\WeldingProcess;
use App\Models\Eps;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RqsJointTransitionSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_rqs_identity_columns_allow_null_welder_and_repeated_sinete_while_joints_link_to_rqs(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $rqsA = Rqs::create([
            'welder_id' => null,
            'welder_name' => 'João Soldador',
            'sinete' => 'JS-01',
            'code' => 'RQS-TRANS-001',
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);

        $rqsB = Rqs::create([
            'welder_id' => null,
            'welder_name' => 'João Soldador',
            'sinete' => 'JS-01',
            'code' => 'RQS-TRANS-002',
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);

        $rqsA->refresh();
        $rqsB->refresh();

        $this->assertNull($rqsA->welder_id);
        $this->assertSame('João Soldador', $rqsA->welder_name);
        $this->assertSame('JS-01', $rqsA->sinete);
        $this->assertSame(RqsStatus::Active, $rqsA->status);
        $this->assertNull($rqsA->welder);
        $this->assertSame($rqsB->sinete, $rqsA->sinete);

        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);

        $joint = Joint::create([
            'project_id' => $project->id,
            'code' => 'J-TRANS-001',
            'welder_id' => null,
            'rqs_id' => $rqsA->id,
            'eps_id' => $eps->id,
        ]);

        $unlinkedJoint = Joint::create([
            'project_id' => $project->id,
            'code' => 'J-TRANS-002',
            'welder_id' => null,
            'eps_id' => $eps->id,
        ]);

        $joint->refresh();
        $unlinkedJoint->refresh();

        $this->assertNull($joint->welder_id);
        $this->assertSame($rqsA->id, $joint->rqs_id);
        $this->assertTrue($joint->rqs->is($rqsA));
        $this->assertNull($joint->welder);
        $this->assertCount(1, $rqsA->joints()->get());
        $this->assertTrue($rqsA->joints()->first()?->is($joint));
        $this->assertNull($unlinkedJoint->rqs_id);
        $this->assertNull($unlinkedJoint->rqs);

        try {
            $rqsA->forceDelete();
            $this->fail('Era esperada uma violação de FK RESTRICT ao excluir a RQS vinculada a uma junta.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $joint->forceDelete();
        $rqsA->forceDelete();

        $this->assertDatabaseMissing('rqs', ['id' => $rqsA->id]);
        $this->assertDatabaseHas('rqs', ['id' => $rqsB->id]);
    }

    public function test_transitional_factories_keep_rqs_identity_and_joint_links_coherent(): void
    {
        $tenant = Tenant::factory()->create();

        $rqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $rqs->refresh();

        $this->assertNull($rqs->welder_id);
        $this->assertNull($rqs->welder);
        $this->assertNotNull($rqs->welder_name);
        $this->assertNotNull($rqs->sinete);

        $joint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $joint->refresh();

        $this->assertNotNull($joint->rqs_id);
        $this->assertNotNull($joint->rqs);
        $this->assertSame($tenant->id, $joint->rqs->tenant_id);
        $this->assertSame($joint->rqs->welder_id, $joint->welder_id);
        $this->assertNull($joint->welder_id);
        $this->assertNull($joint->welder);

        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $existingRqs = Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
        ]);

        $this->assertSame($welder->name, $existingRqs->welder_name);
        $this->assertSame($welder->sinete, $existingRqs->sinete);

        $jointForWelder = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
        ]);

        $this->assertSame($existingRqs->id, $jointForWelder->rqs_id);
        $this->assertSame($welder->id, $jointForWelder->welder_id);

        $explicitRqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $jointForRqs = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'rqs_id' => $explicitRqs->id,
        ]);

        $this->assertSame($explicitRqs->id, $jointForRqs->rqs_id);
        $this->assertSame($explicitRqs->welder_id, $jointForRqs->welder_id);
    }
}
