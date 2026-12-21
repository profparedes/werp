<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\DocumentStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Eps;
use App\Models\Ieis;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class IeisCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_ieis_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'eps_id' => (string) Str::uuid(),
            'project_id' => (string) Str::uuid(),
            'code' => 'IEIS-001/2026',
            'revision' => 'Rev. 0',
        ];

        $this->getJson('/api/ieis')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/ieis', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/ieis/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/ieis/{$id}", ['revision' => 'Rev. 1'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/ieis/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_ieis_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $epsA = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $epsB = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $projectA = Project::factory()->create(['tenant_id' => $tenant->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenant->id]);

        $this->createIeis($tenant, [
            'eps_id' => $epsA->id,
            'project_id' => $projectA->id,
            'code' => 'IEIS-003/2026',
            'description' => 'IEIS TIG inox',
            'status' => DocumentStatus::Active,
        ]);
        $this->createIeis($tenant, [
            'eps_id' => $epsB->id,
            'project_id' => $projectB->id,
            'code' => 'IEIS-001/2026',
            'description' => 'IEIS MIG estrutural',
            'status' => DocumentStatus::Superseded,
        ]);
        $this->createIeis($tenant, [
            'eps_id' => $epsB->id,
            'project_id' => $projectA->id,
            'code' => 'IEIS-002/2026',
            'description' => 'IEIS eletrodo revestido',
            'status' => DocumentStatus::Archived,
        ]);

        $this->asToken($token)->getJson('/api/ieis?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'IEIS-001/2026')
            ->assertJsonPath('data.1.code', 'IEIS-002/2026')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'eps_id',
                        'project_id',
                        'code',
                        'revision',
                        'description',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/ieis?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'IEIS-003/2026');

        $this->asToken($token)->getJson('/api/ieis?search=estrutural')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'IEIS-001/2026');

        $this->asToken($token)->getJson('/api/ieis?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'IEIS-002/2026');

        $this->asToken($token)->getJson("/api/ieis?eps_id={$epsA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'IEIS-003/2026');

        $this->asToken($token)->getJson("/api/ieis?project_id={$projectA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson("/api/ieis?eps_id={$epsB->id}&project_id={$projectA->id}&status=archived")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'IEIS-002/2026');

        $this->asToken($token)->getJson('/api/ieis?sort=code&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'IEIS-003/2026');

        $this->asToken($token)->getJson('/api/ieis?sort='.urlencode('code; DROP TABLE ieis'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'IEIS-001/2026');

        $this->asToken($token)->getJson('/api/ieis?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $epsA = Eps::factory()->create(['tenant_id' => $tenantA->id]);
        $epsB = Eps::factory()->create(['tenant_id' => $tenantB->id]);
        $projectA = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenantB->id]);

        $ieisA = $this->createIeis($tenantA, [
            'eps_id' => $epsA->id,
            'project_id' => $projectA->id,
            'code' => 'IEIS-A/2026',
            'revision' => 'Rev. 2',
            'description' => 'Descrição A',
            'status' => DocumentStatus::Active,
            'notes' => 'Observação',
        ]);
        $ieisB = $this->createIeis($tenantB, [
            'eps_id' => $epsB->id,
            'project_id' => $projectB->id,
            'code' => 'IEIS-B/2026',
        ]);

        $this->asToken($tokenA)->getJson("/api/ieis/{$ieisA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ieisA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.eps_id', $epsA->id)
            ->assertJsonPath('data.project_id', $projectA->id)
            ->assertJsonPath('data.code', 'IEIS-A/2026')
            ->assertJsonPath('data.revision', 'Rev. 2')
            ->assertJsonPath('data.description', 'Descrição A')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $this->asToken($tokenA)->getJson('/api/ieis/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/ieis/{$ieisB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $ieisA->delete();

        $this->asToken($tokenA)->getJson("/api/ieis/{$ieisA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_ieis_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('ieis-store')->plainTextToken;
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-100/2026',
            'revision' => 'Rev. 1',
            'description' => 'Instrução de execução',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/ieis', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.eps_id', $eps->id)
            ->assertJsonPath('data.project_id', $project->id)
            ->assertJsonPath('data.code', 'IEIS-100/2026')
            ->assertJsonPath('data.revision', 'Rev. 1')
            ->assertJsonPath('data.description', 'Instrução de execução')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $ieisId = $response->json('data.id');

        $this->assertDatabaseHas('ieis', [
            'id' => $ieisId,
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-100/2026',
        ]);
        $this->assertDatabaseMissing('ieis', [
            'id' => $ieisId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('ieis', $audit->entity_type);
        $this->assertSame($ieisId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'IEIS-100/2026',
                'description' => 'Instrução de execução',
                'eps_id' => $eps->id,
                'notes' => 'Observação',
                'project_id' => $project->id,
                'revision' => 'Rev. 1',
                'status' => 'active',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_references_and_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);

        $empty = $this->asToken($token)->postJson('/api/ieis', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['eps_id', 'project_id', 'code', 'revision'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidStatus = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-INV',
            'revision' => 'Rev. 0',
            'status' => 'expired',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $foreignEps = Eps::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreignEpsResponse = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $foreignEps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-FOREIGN-EPS',
            'revision' => 'Rev. 0',
        ]);
        $foreignEpsResponse->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('eps_id', $foreignEpsResponse->json('error.details'));

        $foreignProject = Project::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreignProjectResponse = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $foreignProject->id,
            'code' => 'IEIS-FOREIGN-PROJECT',
            'revision' => 'Rev. 0',
        ]);
        $foreignProjectResponse->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('project_id', $foreignProjectResponse->json('error.details'));

        $deletedEps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $deletedEps->delete();
        $deletedProject = Project::factory()->create(['tenant_id' => $tenant->id]);
        $deletedProject->delete();
        $deletedRefs = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $deletedEps->id,
            'project_id' => $deletedProject->id,
            'code' => 'IEIS-DELETED-REFS',
            'revision' => 'Rev. 0',
        ]);
        $deletedRefs->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('eps_id', $deletedRefs->json('error.details'));
        $this->assertArrayHasKey('project_id', $deletedRefs->json('error.details'));

        $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-DUP',
        ]);

        $duplicate = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-DUP',
            'revision' => 'Rev. 0',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-SOFT',
        ]);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-SOFT',
            'revision' => 'Rev. 0',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('ieis', 2);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-MIN',
            'revision' => 'Rev. 0',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code_and_invalid_references(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('ieis-update')->plainTextToken;

        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $otherEps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $otherProject = Project::factory()->create(['tenant_id' => $tenant->id]);
        $ieis = $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-OLD',
            'revision' => 'Rev. 0',
            'description' => null,
            'status' => DocumentStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/ieis/{$ieis->id}", [
            'eps_id' => $otherEps->id,
            'project_id' => $otherProject->id,
            'code' => 'IEIS-OLD',
            'revision' => 'Rev. 1',
            'description' => 'Nova descrição',
            'status' => 'superseded',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $ieis->id)
            ->assertJsonPath('data.eps_id', $otherEps->id)
            ->assertJsonPath('data.project_id', $otherProject->id)
            ->assertJsonPath('data.code', 'IEIS-OLD')
            ->assertJsonPath('data.revision', 'Rev. 1')
            ->assertJsonPath('data.description', 'Nova descrição')
            ->assertJsonPath('data.status', 'superseded')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('ieis', $audit->entity_type);
        $this->assertSame($ieis->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'description' => null,
                'eps_id' => $eps->id,
                'notes' => null,
                'project_id' => $project->id,
                'revision' => 'Rev. 0',
                'status' => 'active',
            ],
            'after' => [
                'description' => 'Nova descrição',
                'eps_id' => $otherEps->id,
                'notes' => 'Atualizada',
                'project_id' => $otherProject->id,
                'revision' => 'Rev. 1',
                'status' => 'superseded',
            ],
        ], $audit->diff);

        $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-DUP',
        ]);

        $duplicate = $this->asToken($token)->putJson("/api/ieis/{$ieis->id}", [
            'code' => 'IEIS-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $foreignEps = Eps::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreignProject = Project::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreign = $this->asToken($token)->putJson("/api/ieis/{$ieis->id}", [
            'eps_id' => $foreignEps->id,
            'project_id' => $foreignProject->id,
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('eps_id', $foreign->json('error.details'));
        $this->assertArrayHasKey('project_id', $foreign->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/ieis/{$ieis->id}", [
            'status' => 'invalid',
            'revision' => '',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['status', 'revision'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('ieis-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/ieis/{$ieis->id}", ['revision' => 'Rev. 9'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('ieis-delete')->plainTextToken;
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $ieis = $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-DEL',
            'revision' => 'Rev. 0',
            'description' => 'Descrição',
            'status' => DocumentStatus::Archived,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/ieis/{$ieis->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('ieis', ['id' => $ieis->id]);
        $this->assertDatabaseHas('ieis', ['id' => $ieis->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('ieis', $audit->entity_type);
        $this->assertSame($ieis->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('IEIS-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/ieis/{$ieis->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/ieis/{$ieis->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/ieis')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $ieis = $this->createIeis($tenant, [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-BASE',
        ]);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('ieis-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/ieis')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/ieis/{$ieis->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ieis->id);

        $this->asToken($viewerToken)->postJson('/api/ieis', [
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-VIEWER',
            'revision' => 'Rev. 0',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/ieis/{$ieis->id}", ['revision' => 'Rev. 9'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/ieis/{$ieis->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('ieis-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/ieis', [
                'eps_id' => $eps->id,
                'project_id' => $project->id,
                'code' => 'IEIS-'.$role->value,
                'revision' => 'Rev. 0',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('ieis', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_references_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $epsA = Eps::factory()->create(['tenant_id' => $tenantA->id]);
        $epsB = Eps::factory()->create(['tenant_id' => $tenantB->id]);
        $projectA = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $projectB = Project::factory()->create(['tenant_id' => $tenantB->id]);
        $ieisA = $this->createIeis($tenantA, [
            'eps_id' => $epsA->id,
            'project_id' => $projectA->id,
            'code' => 'IEIS-SAME',
        ]);
        $ieisB = $this->createIeis($tenantB, [
            'eps_id' => $epsB->id,
            'project_id' => $projectB->id,
            'code' => 'IEIS-OTHER',
        ]);

        $this->asToken($tokenA)->getJson('/api/ieis')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $ieisA->id);

        $this->asToken($tokenA)->getJson("/api/ieis/{$ieisB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/ieis/{$ieisB->id}", ['revision' => 'Rev. 9'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/ieis/{$ieisB->id}")->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/ieis', [
            'eps_id' => $epsB->id,
            'project_id' => $projectB->id,
            'code' => 'IEIS-SAME',
            'revision' => 'Rev. 0',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/ieis', [
            'eps_id' => $epsA->id,
            'project_id' => $projectA->id,
            'code' => 'IEIS-OTHER',
            'revision' => 'Rev. 0',
        ])->assertCreated();

        // EPS e projeto de outro tenant são rejeitados.
        $this->asToken($tokenA)->postJson('/api/ieis', [
            'eps_id' => $epsB->id,
            'project_id' => $projectB->id,
            'code' => 'IEIS-FOREIGN',
            'revision' => 'Rev. 0',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['eps_id', 'project_id']]]);

        $this->assertDatabaseHas('ieis', ['id' => $ieisA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('ieis', ['id' => $ieisB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('ieis', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('ieis-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createIeis(Tenant $tenant, array $attributes = []): Ieis
    {
        return Ieis::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
