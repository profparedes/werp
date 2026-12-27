<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\UserRole;
use App\Enums\WeldingPosition;
use App\Models\AuditLog;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Inspection;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class JointCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_joints_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'project_id' => (string) Str::uuid(),
            'rqs_id' => (string) Str::uuid(),
            'eps_id' => (string) Str::uuid(),
            'code' => 'J-001',
        ];

        $this->getJson('/api/joints')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/joints', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/joints/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/joints/{$id}", ['code' => 'J-002'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/joints/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_joints_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $projectA = Project::factory()->create(['tenant_id' => $tenant->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqsA = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $rqsB = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);

        $this->createJoint($tenant, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $eps->id,
            'code' => 'J-003',
            'status' => JointStatus::Approved,
            'weld_date' => '2026-01-10',
            'inspection_date' => '2026-01-11',
        ]);
        $this->createJoint($tenant, [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $eps->id,
            'code' => 'J-001',
            'status' => JointStatus::Pending,
            'weld_date' => null,
            'inspection_date' => null,
        ]);
        $this->createJoint($tenant, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $eps->id,
            'code' => 'J-002',
            'status' => JointStatus::Welded,
            'weld_date' => '2026-02-10',
            'inspection_date' => null,
        ]);

        $list = $this->asToken($token)->getJson('/api/joints?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'J-001')
            ->assertJsonPath('data.1.code', 'J-002')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'project_id',
                        'code',
                        'rqs_id',
                        'eps_id',
                        'joint_type',
                        'position',
                        'consumable_id',
                        'equipment_id',
                        'weld_date',
                        'inspection_date',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->assertArrayNotHasKey('welder_id', $list->json('data.0'));

        $this->asToken($token)->getJson('/api/joints?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'J-003');

        $this->asToken($token)->getJson('/api/joints?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'J-002');

        $this->asToken($token)->getJson("/api/joints?project_id={$projectA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson("/api/joints?rqs_id={$rqsA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'J-003');

        $this->asToken($token)->getJson('/api/joints?status=welded')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'J-002');

        $this->asToken($token)->getJson("/api/joints?project_id={$projectA->id}&rqs_id={$rqsB->id}&status=welded")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'J-002');

        $this->asToken($token)->getJson('/api/joints?sort=code&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'J-003');

        $this->asToken($token)->getJson('/api/joints?sort=rqs_id&direction=asc')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/joints?sort='.urlencode('code; DROP TABLE joints'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'J-001');

        $this->asToken($token)->getJson('/api/joints?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $projectA = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $rqsA = Rqs::factory()->create(['tenant_id' => $tenantA->id]);
        $epsA = Eps::factory()->create(['tenant_id' => $tenantA->id]);
        $consumableA = Consumable::factory()->create(['tenant_id' => $tenantA->id]);
        $equipmentA = Equipment::factory()->create(['tenant_id' => $tenantA->id]);

        $jointA = $this->createJoint($tenantA, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $epsA->id,
            'consumable_id' => $consumableA->id,
            'equipment_id' => $equipmentA->id,
            'code' => 'J-100',
            'joint_type' => JointType::Butt,
            'position' => WeldingPosition::G6,
            'weld_date' => '2026-01-10',
            'inspection_date' => '2026-01-12',
            'status' => JointStatus::Approved,
            'notes' => 'Observação',
        ]);
        $jointB = Joint::factory()->create(['tenant_id' => $tenantB->id]);

        $show = $this->asToken($tokenA)->getJson("/api/joints/{$jointA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $jointA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.project_id', $projectA->id)
            ->assertJsonPath('data.code', 'J-100')
            ->assertJsonPath('data.rqs_id', $rqsA->id)
            ->assertJsonPath('data.eps_id', $epsA->id)
            ->assertJsonPath('data.joint_type', 'butt')
            ->assertJsonPath('data.position', '6g')
            ->assertJsonPath('data.consumable_id', $consumableA->id)
            ->assertJsonPath('data.equipment_id', $equipmentA->id)
            ->assertJsonPath('data.weld_date', '2026-01-10')
            ->assertJsonPath('data.inspection_date', '2026-01-12')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.notes', 'Observação');

        $this->assertArrayNotHasKey('welder_id', $show->json('data'));

        $this->asToken($tokenA)->getJson('/api/joints/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/joints/{$jointB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $jointA->delete();

        $this->asToken($tokenA)->getJson("/api/joints/{$jointA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_joint_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('joints-store')->plainTextToken;

        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $consumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $equipment = Equipment::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'project_id' => $project->id,
            'code' => 'J-100/2026',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'joint_type' => 'butt',
            'position' => '6g',
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
            'weld_date' => '2026-01-10',
            'inspection_date' => '2026-01-11',
            'status' => 'welded',
            'notes' => 'Junta de topo',
        ];

        $response = $this->asToken($token)->postJson('/api/joints', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.project_id', $project->id)
            ->assertJsonPath('data.code', 'J-100/2026')
            ->assertJsonPath('data.rqs_id', $rqs->id)
            ->assertJsonPath('data.eps_id', $eps->id)
            ->assertJsonPath('data.joint_type', 'butt')
            ->assertJsonPath('data.position', '6g')
            ->assertJsonPath('data.consumable_id', $consumable->id)
            ->assertJsonPath('data.equipment_id', $equipment->id)
            ->assertJsonPath('data.weld_date', '2026-01-10')
            ->assertJsonPath('data.inspection_date', '2026-01-11')
            ->assertJsonPath('data.status', 'welded')
            ->assertJsonPath('data.notes', 'Junta de topo');

        $jointId = $response->json('data.id');

        $this->assertDatabaseHas('joints', [
            'id' => $jointId,
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'code' => 'J-100/2026',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
        ]);
        $this->assertDatabaseMissing('joints', [
            'id' => $jointId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('joints', $audit->entity_type);
        $this->assertSame($jointId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'J-100/2026',
                'consumable_id' => $consumable->id,
                'eps_id' => $eps->id,
                'equipment_id' => $equipment->id,
                'inspection_date' => '2026-01-11',
                'joint_type' => 'butt',
                'notes' => 'Junta de topo',
                'position' => '6g',
                'project_id' => $project->id,
                'rqs_id' => $rqs->id,
                'status' => 'welded',
                'weld_date' => '2026-01-10',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_references_dates_and_scoped_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $projectA = Project::factory()->create(['tenant_id' => $tenant->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $consumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $equipment = Equipment::factory()->create(['tenant_id' => $tenant->id]);

        $empty = $this->asToken($token)->postJson('/api/joints', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['project_id', 'code', 'rqs_id', 'eps_id'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidEnums = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-INV',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'joint_type' => 'socket',
            'position' => '7g',
            'status' => 'cancelled',
        ]);
        $invalidEnums->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_type', 'position', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalidEnums->json('error.details'));
        }

        $foreign = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => Project::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'code' => 'J-FOREIGN',
            'rqs_id' => Rqs::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'eps_id' => Eps::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'consumable_id' => Consumable::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'equipment_id' => Equipment::factory()->create(['tenant_id' => $otherTenant->id])->id,
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['project_id', 'rqs_id', 'eps_id', 'consumable_id', 'equipment_id'] as $field) {
            $this->assertArrayHasKey($field, $foreign->json('error.details'));
        }

        $deletedProject = Project::factory()->create(['tenant_id' => $tenant->id]);
        $deletedProject->delete();
        $deletedRqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $deletedRqs->delete();
        $deletedEps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $deletedEps->delete();
        $deletedConsumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $deletedConsumable->delete();
        $deletedEquipment = Equipment::factory()->create(['tenant_id' => $tenant->id]);
        $deletedEquipment->delete();

        $deleted = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $deletedProject->id,
            'code' => 'J-DELETED-REFS',
            'rqs_id' => $deletedRqs->id,
            'eps_id' => $deletedEps->id,
            'consumable_id' => $deletedConsumable->id,
            'equipment_id' => $deletedEquipment->id,
        ]);
        $deleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['project_id', 'rqs_id', 'eps_id', 'consumable_id', 'equipment_id'] as $field) {
            $this->assertArrayHasKey($field, $deleted->json('error.details'));
        }

        $incoherentDates = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-DATES',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'weld_date' => '2026-02-10',
            'inspection_date' => '2026-02-01',
        ]);
        $incoherentDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('inspection_date', $incoherentDates->json('error.details'));

        $invalidDates = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-BAD-DATES',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'weld_date' => '2026-02-30',
            'inspection_date' => 'invalid',
        ]);
        $invalidDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('weld_date', $invalidDates->json('error.details'));
        $this->assertArrayHasKey('inspection_date', $invalidDates->json('error.details'));

        $this->createJoint($tenant, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-DUP',
        ]);

        $duplicate = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-DUP',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createJoint($tenant, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-SOFT',
        ]);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-SOFT',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('audit_log', 0);

        $sameCodeOtherProject = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectB->id,
            'code' => 'J-DUP',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
        ]);
        $sameCodeOtherProject->assertCreated()
            ->assertJsonPath('data.project_id', $projectB->id)
            ->assertJsonPath('data.code', 'J-DUP');

        $minimal = $this->asToken($token)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'code' => 'J-MIN',
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.joint_type', null)
            ->assertJsonPath('data.position', null)
            ->assertJsonPath('data.consumable_id', null)
            ->assertJsonPath('data.equipment_id', null)
            ->assertJsonPath('data.weld_date', null)
            ->assertJsonPath('data.inspection_date', null)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.notes', null);
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code_and_invalid_references(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('joints-update')->plainTextToken;

        $projectA = Project::factory()->create(['tenant_id' => $tenant->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqsA = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $rqsB = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $epsA = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $epsB = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $consumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $equipment = Equipment::factory()->create(['tenant_id' => $tenant->id]);

        $joint = $this->createJoint($tenant, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $epsA->id,
            'consumable_id' => null,
            'equipment_id' => null,
            'code' => 'J-OLD',
            'joint_type' => JointType::Butt,
            'position' => WeldingPosition::G6,
            'weld_date' => '2026-01-10',
            'inspection_date' => '2026-01-20',
            'status' => JointStatus::Pending,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $epsB->id,
            'consumable_id' => $consumable->id,
            'equipment_id' => $equipment->id,
            'code' => 'J-OLD',
            'joint_type' => 'fillet',
            'position' => '3g',
            'weld_date' => '2026-02-01',
            'inspection_date' => '2026-02-05',
            'status' => 'approved',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $joint->id)
            ->assertJsonPath('data.project_id', $projectB->id)
            ->assertJsonPath('data.rqs_id', $rqsB->id)
            ->assertJsonPath('data.eps_id', $epsB->id)
            ->assertJsonPath('data.consumable_id', $consumable->id)
            ->assertJsonPath('data.equipment_id', $equipment->id)
            ->assertJsonPath('data.code', 'J-OLD')
            ->assertJsonPath('data.joint_type', 'fillet')
            ->assertJsonPath('data.position', '3g')
            ->assertJsonPath('data.weld_date', '2026-02-01')
            ->assertJsonPath('data.inspection_date', '2026-02-05')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('joints', $audit->entity_type);
        $this->assertSame($joint->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'consumable_id' => null,
                'eps_id' => $epsA->id,
                'equipment_id' => null,
                'inspection_date' => '2026-01-20',
                'joint_type' => 'butt',
                'notes' => null,
                'position' => '6g',
                'project_id' => $projectA->id,
                'rqs_id' => $rqsA->id,
                'status' => 'pending',
                'weld_date' => '2026-01-10',
            ],
            'after' => [
                'consumable_id' => $consumable->id,
                'eps_id' => $epsB->id,
                'equipment_id' => $equipment->id,
                'inspection_date' => '2026-02-05',
                'joint_type' => 'fillet',
                'notes' => 'Atualizada',
                'position' => '3g',
                'project_id' => $projectB->id,
                'rqs_id' => $rqsB->id,
                'status' => 'approved',
                'weld_date' => '2026-02-01',
            ],
        ], $audit->diff);

        $this->createJoint($tenant, [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $epsA->id,
            'code' => 'J-DUP',
        ]);

        $duplicate = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'code' => 'J-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $foreign = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'project_id' => Project::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'rqs_id' => Rqs::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'eps_id' => Eps::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'consumable_id' => Consumable::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'equipment_id' => Equipment::factory()->create(['tenant_id' => $otherTenant->id])->id,
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['project_id', 'rqs_id', 'eps_id', 'consumable_id', 'equipment_id'] as $field) {
            $this->assertArrayHasKey($field, $foreign->json('error.details'));
        }

        $deletedProject = Project::factory()->create(['tenant_id' => $tenant->id]);
        $deletedProject->delete();
        $deleted = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'project_id' => $deletedProject->id,
        ]);
        $deleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('project_id', $deleted->json('error.details'));

        $deletedRqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $deletedRqs->delete();
        $deletedReference = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'rqs_id' => $deletedRqs->id,
        ]);
        $deletedReference->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('rqs_id', $deletedReference->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'joint_type' => 'invalid',
            'position' => 'invalid',
            'status' => 'invalid',
            'weld_date' => 'invalid',
            'code' => '',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_type', 'position', 'status', 'weld_date', 'code'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $incoherentWeld = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'weld_date' => '2026-02-10',
        ]);
        $incoherentWeld->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('inspection_date', $incoherentWeld->json('error.details'));

        $incoherentInspection = $this->asToken($token)->putJson("/api/joints/{$joint->id}", [
            'inspection_date' => '2026-01-25',
        ]);
        $incoherentInspection->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('inspection_date', $incoherentInspection->json('error.details'));

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('joints-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/joints/{$joint->id}", ['code' => 'J-VIEWER'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('joints-delete')->plainTextToken;
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $joint = $this->createJoint($tenant, [
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-DEL',
            'joint_type' => JointType::Butt,
            'position' => WeldingPosition::G2,
            'status' => JointStatus::Welded,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/joints/{$joint->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('joints', ['id' => $joint->id]);
        $this->assertDatabaseHas('joints', ['id' => $joint->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('joints', $audit->entity_type);
        $this->assertSame($joint->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('J-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/joints/{$joint->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/joints/{$joint->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/joints')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_destroy_returns_conflict_when_active_inspections_exist(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('joints-delete-dependents')->plainTextToken;
        $joint = $this->createJoint($tenant, ['code' => 'J-WITH-INSPECTIONS']);

        $inspectionA = Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
        ]);
        $inspectionB = Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
        ]);

        $this->asToken($token)->deleteJson("/api/joints/{$joint->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.message', 'Não é possível excluir a junta porque existem inspeções vinculadas.')
            ->assertJsonPath('error.details.dependents.inspections', 2);
        $this->assertNotSoftDeleted('joints', ['id' => $joint->id]);
        $this->assertDatabaseCount('audit_log', 0);

        $inspectionA->delete();

        $this->asToken($token)->deleteJson("/api/joints/{$joint->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.details.dependents.inspections', 1);

        $inspectionB->delete();

        $this->asToken($token)->deleteJson("/api/joints/{$joint->id}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertSoftDeleted('joints', ['id' => $joint->id]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $joint = $this->createJoint($tenant, [
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-BASE',
        ]);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('joints-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/joints')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/joints/{$joint->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $joint->id);

        $this->asToken($viewerToken)->postJson('/api/joints', [
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-VIEWER',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/joints/{$joint->id}", ['code' => 'J-VIEWER'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/joints/{$joint->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('joints-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/joints', [
                'project_id' => $project->id,
                'rqs_id' => $rqs->id,
                'eps_id' => $eps->id,
                'code' => 'J-'.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('joints', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_references_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $projectA = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenantB->id]);
        $rqsA = Rqs::factory()->create(['tenant_id' => $tenantA->id]);
        $rqsB = Rqs::factory()->create(['tenant_id' => $tenantB->id]);
        $epsA = Eps::factory()->create(['tenant_id' => $tenantA->id]);
        $epsB = Eps::factory()->create(['tenant_id' => $tenantB->id]);

        $jointA = $this->createJoint($tenantA, [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $epsA->id,
            'code' => 'J-SAME',
        ]);
        $jointB = $this->createJoint($tenantB, [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $epsB->id,
            'code' => 'J-OTHER',
        ]);

        $this->asToken($tokenA)->getJson('/api/joints')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $jointA->id);

        $this->asToken($tokenA)->getJson("/api/joints/{$jointB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/joints/{$jointB->id}", ['code' => 'J-X'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/joints/{$jointB->id}")->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/joints', [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $epsB->id,
            'code' => 'J-SAME',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/joints', [
            'project_id' => $projectA->id,
            'rqs_id' => $rqsA->id,
            'eps_id' => $epsA->id,
            'code' => 'J-OTHER',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/joints', [
            'project_id' => $projectB->id,
            'rqs_id' => $rqsB->id,
            'eps_id' => $epsB->id,
            'code' => 'J-FOREIGN',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['project_id', 'rqs_id', 'eps_id']]]);

        $this->assertDatabaseHas('joints', ['id' => $jointA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('joints', ['id' => $jointB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('joints', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('joints-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createJoint(Tenant $tenant, array $attributes = []): Joint
    {
        return Joint::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
