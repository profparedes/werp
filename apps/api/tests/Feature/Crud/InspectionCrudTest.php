<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class InspectionCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_inspections_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'joint_id' => (string) Str::uuid(),
            'inspector_id' => (string) Str::uuid(),
            'type' => 'vt',
            'code' => 'LAU-001/2026',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ];

        $this->getJson('/api/inspections')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/inspections', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/inspections/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/inspections/{$id}", ['result' => 'approved'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/inspections/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_inspections_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $jointA = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $jointB = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspectorA = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $inspectorB = Inspector::factory()->create(['tenant_id' => $tenant->id]);

        $this->createInspection($tenant, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'type' => InspectionType::Vt,
            'code' => 'LAU-003/2026',
            'inspection_date' => '2026-01-10',
            'result' => InspectionResult::Approved,
        ]);
        $this->createInspection($tenant, [
            'joint_id' => $jointB->id,
            'inspector_id' => $inspectorB->id,
            'type' => InspectionType::Rx,
            'code' => 'LAU-001/2026',
            'inspection_date' => '2026-01-11',
            'result' => InspectionResult::Pending,
        ]);
        $this->createInspection($tenant, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorB->id,
            'type' => InspectionType::Us,
            'code' => 'LAU-002/2026',
            'inspection_date' => '2026-01-12',
            'result' => InspectionResult::Rejected,
        ]);

        $this->asToken($token)->getJson('/api/inspections?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'LAU-001/2026')
            ->assertJsonPath('data.1.code', 'LAU-002/2026')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'joint_id',
                        'inspector_id',
                        'type',
                        'code',
                        'inspection_date',
                        'result',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/inspections?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'LAU-003/2026');

        $this->asToken($token)->getJson('/api/inspections?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'LAU-002/2026');

        $this->asToken($token)->getJson("/api/inspections?joint_id={$jointA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson("/api/inspections?inspector_id={$inspectorA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'LAU-003/2026');

        $this->asToken($token)->getJson('/api/inspections?type=rx')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'LAU-001/2026');

        $this->asToken($token)->getJson('/api/inspections?result=rejected')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'LAU-002/2026');

        $this->asToken($token)->getJson("/api/inspections?joint_id={$jointA->id}&inspector_id={$inspectorB->id}&type=us&result=rejected")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'LAU-002/2026');

        $this->asToken($token)->getJson('/api/inspections?sort=code&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'LAU-003/2026');

        $this->asToken($token)->getJson('/api/inspections?sort='.urlencode('code; DROP TABLE inspections'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'LAU-001/2026');

        $this->asToken($token)->getJson('/api/inspections?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $jointA = Joint::factory()->create(['tenant_id' => $tenantA->id]);
        $inspectorA = Inspector::factory()->create(['tenant_id' => $tenantA->id]);
        $inspectionA = $this->createInspection($tenantA, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'type' => InspectionType::Rx,
            'code' => 'LAU-A/2026',
            'inspection_date' => '2026-01-10',
            'result' => InspectionResult::Approved,
            'notes' => 'Observação',
        ]);
        $inspectionB = Inspection::factory()->create(['tenant_id' => $tenantB->id]);

        $this->asToken($tokenA)->getJson("/api/inspections/{$inspectionA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $inspectionA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.joint_id', $jointA->id)
            ->assertJsonPath('data.inspector_id', $inspectorA->id)
            ->assertJsonPath('data.type', 'rx')
            ->assertJsonPath('data.code', 'LAU-A/2026')
            ->assertJsonPath('data.inspection_date', '2026-01-10')
            ->assertJsonPath('data.result', 'approved')
            ->assertJsonPath('data.notes', 'Observação');

        $this->asToken($tokenA)->getJson('/api/inspections/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/inspections/{$inspectionB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $inspectionA->delete();

        $this->asToken($tokenA)->getJson("/api/inspections/{$inspectionA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_inspection_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('inspections-store')->plainTextToken;
        $joint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'rx',
            'code' => 'LAU-100/2026',
            'inspection_date' => '2026-03-15',
            'result' => 'approved',
            'notes' => 'Laudo aprovado',
        ];

        $response = $this->asToken($token)->postJson('/api/inspections', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.joint_id', $joint->id)
            ->assertJsonPath('data.inspector_id', $inspector->id)
            ->assertJsonPath('data.type', 'rx')
            ->assertJsonPath('data.code', 'LAU-100/2026')
            ->assertJsonPath('data.inspection_date', '2026-03-15')
            ->assertJsonPath('data.result', 'approved')
            ->assertJsonPath('data.notes', 'Laudo aprovado');

        $inspectionId = $response->json('data.id');

        $this->assertDatabaseHas('inspections', [
            'id' => $inspectionId,
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'rx',
            'code' => 'LAU-100/2026',
            'result' => 'approved',
        ]);
        $this->assertDatabaseMissing('inspections', [
            'id' => $inspectionId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('inspections', $audit->entity_type);
        $this->assertSame($inspectionId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'LAU-100/2026',
                'inspection_date' => '2026-03-15',
                'inspector_id' => $inspector->id,
                'joint_id' => $joint->id,
                'notes' => 'Laudo aprovado',
                'result' => 'approved',
                'type' => 'rx',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_references_dates_and_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $joint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);

        $empty = $this->asToken($token)->postJson('/api/inspections', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_id', 'inspector_id', 'type', 'code', 'inspection_date', 'result'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidEnums = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'ultrasound',
            'code' => 'LAU-INV',
            'inspection_date' => '2026-02-30',
            'result' => 'invalid',
        ]);
        $invalidEnums->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['type', 'inspection_date', 'result'] as $field) {
            $this->assertArrayHasKey($field, $invalidEnums->json('error.details'));
        }

        $foreign = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => Joint::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'inspector_id' => Inspector::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'type' => 'vt',
            'code' => 'LAU-FOREIGN',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_id', 'inspector_id'] as $field) {
            $this->assertArrayHasKey($field, $foreign->json('error.details'));
        }

        $deletedJoint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $deletedJoint->delete();
        $deletedInspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $deletedInspector->delete();

        $deleted = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => $deletedJoint->id,
            'inspector_id' => $deletedInspector->id,
            'type' => 'vt',
            'code' => 'LAU-DELETED-REFS',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ]);
        $deleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_id', 'inspector_id'] as $field) {
            $this->assertArrayHasKey($field, $deleted->json('error.details'));
        }

        $this->createInspection($tenant, [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'code' => 'LAU-DUP',
        ]);

        $duplicate = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'vt',
            'code' => 'LAU-DUP',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createInspection($tenant, [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'code' => 'LAU-SOFT',
        ]);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'vt',
            'code' => 'LAU-SOFT',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/inspections', [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'vt',
            'code' => 'LAU-MIN',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.result', 'pending');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code_and_invalid_references(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('inspections-update')->plainTextToken;

        $jointA = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $jointB = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspectorA = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $inspectorB = Inspector::factory()->create(['tenant_id' => $tenant->id]);

        $inspection = $this->createInspection($tenant, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'type' => InspectionType::Vt,
            'code' => 'LAU-OLD',
            'inspection_date' => '2026-01-10',
            'result' => InspectionResult::Pending,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/inspections/{$inspection->id}", [
            'joint_id' => $jointB->id,
            'inspector_id' => $inspectorB->id,
            'type' => 'pm',
            'code' => 'LAU-OLD',
            'inspection_date' => '2026-02-15',
            'result' => 'rejected',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $inspection->id)
            ->assertJsonPath('data.joint_id', $jointB->id)
            ->assertJsonPath('data.inspector_id', $inspectorB->id)
            ->assertJsonPath('data.type', 'pm')
            ->assertJsonPath('data.code', 'LAU-OLD')
            ->assertJsonPath('data.inspection_date', '2026-02-15')
            ->assertJsonPath('data.result', 'rejected')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('inspections', $audit->entity_type);
        $this->assertSame($inspection->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'inspection_date' => '2026-01-10',
                'inspector_id' => $inspectorA->id,
                'joint_id' => $jointA->id,
                'notes' => null,
                'result' => 'pending',
                'type' => 'vt',
            ],
            'after' => [
                'inspection_date' => '2026-02-15',
                'inspector_id' => $inspectorB->id,
                'joint_id' => $jointB->id,
                'notes' => 'Atualizada',
                'result' => 'rejected',
                'type' => 'pm',
            ],
        ], $audit->diff);

        $this->createInspection($tenant, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'code' => 'LAU-DUP',
        ]);

        $duplicate = $this->asToken($token)->putJson("/api/inspections/{$inspection->id}", [
            'code' => 'LAU-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $foreign = $this->asToken($token)->putJson("/api/inspections/{$inspection->id}", [
            'joint_id' => Joint::factory()->create(['tenant_id' => $otherTenant->id])->id,
            'inspector_id' => Inspector::factory()->create(['tenant_id' => $otherTenant->id])->id,
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['joint_id', 'inspector_id'] as $field) {
            $this->assertArrayHasKey($field, $foreign->json('error.details'));
        }

        $deletedJoint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $deletedJoint->delete();
        $deleted = $this->asToken($token)->putJson("/api/inspections/{$inspection->id}", [
            'joint_id' => $deletedJoint->id,
        ]);
        $deleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('joint_id', $deleted->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/inspections/{$inspection->id}", [
            'type' => 'invalid',
            'result' => 'invalid',
            'inspection_date' => '2026-02-30',
            'code' => '',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['type', 'result', 'inspection_date', 'code'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('inspections-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/inspections/{$inspection->id}", ['result' => 'pending'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('inspections-delete')->plainTextToken;
        $joint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $inspection = $this->createInspection($tenant, [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => InspectionType::Lp,
            'code' => 'LAU-DEL',
            'inspection_date' => '2026-01-10',
            'result' => InspectionResult::Rejected,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/inspections/{$inspection->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('inspections', ['id' => $inspection->id]);
        $this->assertDatabaseHas('inspections', ['id' => $inspection->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('inspections', $audit->entity_type);
        $this->assertSame($inspection->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('LAU-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/inspections/{$inspection->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/inspections/{$inspection->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/inspections')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $joint = Joint::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $inspection = $this->createInspection($tenant, [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'code' => 'LAU-BASE',
        ]);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('inspections-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/inspections')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/inspections/{$inspection->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $inspection->id);

        $this->asToken($viewerToken)->postJson('/api/inspections', [
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'type' => 'vt',
            'code' => 'LAU-VIEWER',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/inspections/{$inspection->id}", ['result' => 'approved'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/inspections/{$inspection->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('inspections-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/inspections', [
                'joint_id' => $joint->id,
                'inspector_id' => $inspector->id,
                'type' => 'vt',
                'code' => 'LAU-'.$role->value,
                'inspection_date' => '2026-01-10',
                'result' => 'pending',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('inspections', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_references_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $jointA = Joint::factory()->create(['tenant_id' => $tenantA->id]);
        $jointB = Joint::factory()->create(['tenant_id' => $tenantB->id]);
        $inspectorA = Inspector::factory()->create(['tenant_id' => $tenantA->id]);
        $inspectorB = Inspector::factory()->create(['tenant_id' => $tenantB->id]);

        $inspectionA = $this->createInspection($tenantA, [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'code' => 'LAU-SAME',
        ]);
        $inspectionB = $this->createInspection($tenantB, [
            'joint_id' => $jointB->id,
            'inspector_id' => $inspectorB->id,
            'code' => 'LAU-OTHER',
        ]);

        $this->asToken($tokenA)->getJson('/api/inspections')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inspectionA->id);

        $this->asToken($tokenA)->getJson("/api/inspections/{$inspectionB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/inspections/{$inspectionB->id}", ['result' => 'approved'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/inspections/{$inspectionB->id}")->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/inspections', [
            'joint_id' => $jointB->id,
            'inspector_id' => $inspectorB->id,
            'type' => 'vt',
            'code' => 'LAU-SAME',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/inspections', [
            'joint_id' => $jointA->id,
            'inspector_id' => $inspectorA->id,
            'type' => 'vt',
            'code' => 'LAU-OTHER',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ])->assertCreated();

        // Referências de outro tenant são rejeitadas.
        $this->asToken($tokenA)->postJson('/api/inspections', [
            'joint_id' => $jointB->id,
            'inspector_id' => $inspectorB->id,
            'type' => 'vt',
            'code' => 'LAU-FOREIGN',
            'inspection_date' => '2026-01-10',
            'result' => 'pending',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['joint_id', 'inspector_id']]]);

        $this->assertDatabaseHas('inspections', ['id' => $inspectionA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('inspections', ['id' => $inspectionB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('inspections', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('inspections-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createInspection(Tenant $tenant, array $attributes = []): Inspection
    {
        return Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
