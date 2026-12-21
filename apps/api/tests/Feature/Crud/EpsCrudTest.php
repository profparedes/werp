<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\DocumentStatus;
use App\Enums\UserRole;
use App\Enums\WeldingProcess;
use App\Models\AuditLog;
use App\Models\Eps;
use App\Models\Ieis;
use App\Models\Joint;
use App\Models\Rqps;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class EpsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_eps_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'rqps_id' => (string) Str::uuid(),
            'code' => 'EPS-001/2026',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ];

        $this->getJson('/api/eps')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/eps', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/eps/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/eps/{$id}", ['revision' => 'Rev. 1'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/eps/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_eps_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $rqpsA = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $rqpsB = Rqps::factory()->create(['tenant_id' => $tenant->id]);

        $this->createEps($tenant, [
            'rqps_id' => $rqpsA->id,
            'code' => 'EPS-003/2026',
            'process' => WeldingProcess::Tig,
            'description' => 'EPS TIG em inox',
            'status' => DocumentStatus::Active,
        ]);
        $this->createEps($tenant, [
            'rqps_id' => $rqpsB->id,
            'code' => 'EPS-001/2026',
            'process' => WeldingProcess::MigMag,
            'description' => 'EPS MIG/MAG estrutural',
            'status' => DocumentStatus::Superseded,
        ]);
        $this->createEps($tenant, [
            'rqps_id' => $rqpsB->id,
            'code' => 'EPS-002/2026',
            'process' => WeldingProcess::Er,
            'description' => 'EPS eletrodo revestido',
            'status' => DocumentStatus::Archived,
        ]);

        $this->asToken($token)->getJson('/api/eps?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'EPS-001/2026')
            ->assertJsonPath('data.1.code', 'EPS-002/2026')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'rqps_id',
                        'code',
                        'revision',
                        'process',
                        'description',
                        'essential_parameters',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/eps?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'EPS-003/2026');

        $this->asToken($token)->getJson('/api/eps?search=estrutural')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'EPS-001/2026');

        $this->asToken($token)->getJson('/api/eps?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.process', 'er');

        $this->asToken($token)->getJson("/api/eps?rqps_id={$rqpsA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'EPS-003/2026');

        $this->asToken($token)->getJson("/api/eps?rqps_id={$rqpsB->id}&status=archived")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'EPS-002/2026');

        $this->asToken($token)->getJson('/api/eps?process=tig')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'EPS-003/2026');

        $this->asToken($token)->getJson('/api/eps?sort=code&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'EPS-003/2026');

        $this->asToken($token)->getJson('/api/eps?sort='.urlencode('code; DROP TABLE eps'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'EPS-001/2026');

        $this->asToken($token)->getJson('/api/eps?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $rqpsA = Rqps::factory()->create(['tenant_id' => $tenantA->id]);
        $rqpsB = Rqps::factory()->create(['tenant_id' => $tenantB->id]);

        $epsA = $this->createEps($tenantA, [
            'rqps_id' => $rqpsA->id,
            'code' => 'EPS-A/2026',
            'revision' => 'Rev. 2',
            'process' => WeldingProcess::MigMag,
            'description' => 'Descrição A',
            'essential_parameters' => 'Corrente 180–220 A',
            'status' => DocumentStatus::Active,
            'notes' => 'Observação',
        ]);
        $epsB = $this->createEps($tenantB, [
            'rqps_id' => $rqpsB->id,
            'code' => 'EPS-B/2026',
        ]);

        $this->asToken($tokenA)->getJson("/api/eps/{$epsA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $epsA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.rqps_id', $rqpsA->id)
            ->assertJsonPath('data.code', 'EPS-A/2026')
            ->assertJsonPath('data.revision', 'Rev. 2')
            ->assertJsonPath('data.process', 'mig_mag')
            ->assertJsonPath('data.description', 'Descrição A')
            ->assertJsonPath('data.essential_parameters', 'Corrente 180–220 A')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $this->asToken($tokenA)->getJson('/api/eps/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/eps/{$epsB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $epsA->delete();

        $this->asToken($tokenA)->getJson("/api/eps/{$epsA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_eps_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('eps-store')->plainTextToken;
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'rqps_id' => $rqps->id,
            'code' => 'EPS-100/2026',
            'revision' => 'Rev. 1',
            'process' => 'tig',
            'description' => 'Especificação TIG',
            'essential_parameters' => 'Corrente 100–150 A',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/eps', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.rqps_id', $rqps->id)
            ->assertJsonPath('data.code', 'EPS-100/2026')
            ->assertJsonPath('data.revision', 'Rev. 1')
            ->assertJsonPath('data.process', 'tig')
            ->assertJsonPath('data.description', 'Especificação TIG')
            ->assertJsonPath('data.essential_parameters', 'Corrente 100–150 A')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $epsId = $response->json('data.id');

        $this->assertDatabaseHas('eps', [
            'id' => $epsId,
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
            'code' => 'EPS-100/2026',
            'process' => 'tig',
        ]);
        $this->assertDatabaseMissing('eps', [
            'id' => $epsId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('eps', $audit->entity_type);
        $this->assertSame($epsId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'EPS-100/2026',
                'description' => 'Especificação TIG',
                'essential_parameters' => 'Corrente 100–150 A',
                'notes' => 'Observação',
                'process' => 'tig',
                'revision' => 'Rev. 1',
                'rqps_id' => $rqps->id,
                'status' => 'active',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_rqps_reference_and_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);

        $empty = $this->asToken($token)->postJson('/api/eps', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['rqps_id', 'code', 'revision', 'process'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidEnums = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-INV',
            'revision' => 'Rev. 0',
            'process' => 'laser',
            'status' => 'expired',
        ]);
        $invalidEnums->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalidEnums->json('error.details'));
        }

        $foreignRqps = Rqps::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreign = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $foreignRqps->id,
            'code' => 'EPS-FOREIGN',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('rqps_id', $foreign->json('error.details'));

        $deletedRqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $deletedRqps->delete();
        $deleted = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $deletedRqps->id,
            'code' => 'EPS-DELETED-PARENT',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ]);
        $deleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('rqps_id', $deleted->json('error.details'));

        $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-DUP',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-SOFT',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('eps', 2);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/eps', [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-MIN',
            'revision' => 'Rev. 0',
            'process' => 'saw',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.essential_parameters', null)
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code_and_invalid_parent(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('eps-update')->plainTextToken;

        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $otherRqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = $this->createEps($tenant, [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-OLD',
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Tig,
            'description' => null,
            'essential_parameters' => null,
            'status' => DocumentStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/eps/{$eps->id}", [
            'rqps_id' => $otherRqps->id,
            'code' => 'EPS-OLD',
            'revision' => 'Rev. 1',
            'process' => 'mig_mag',
            'description' => 'Nova descrição',
            'essential_parameters' => 'Novos parâmetros',
            'status' => 'superseded',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $eps->id)
            ->assertJsonPath('data.rqps_id', $otherRqps->id)
            ->assertJsonPath('data.code', 'EPS-OLD')
            ->assertJsonPath('data.revision', 'Rev. 1')
            ->assertJsonPath('data.process', 'mig_mag')
            ->assertJsonPath('data.description', 'Nova descrição')
            ->assertJsonPath('data.essential_parameters', 'Novos parâmetros')
            ->assertJsonPath('data.status', 'superseded')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('eps', $audit->entity_type);
        $this->assertSame($eps->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'description' => null,
                'essential_parameters' => null,
                'notes' => null,
                'process' => 'tig',
                'revision' => 'Rev. 0',
                'rqps_id' => $rqps->id,
                'status' => 'active',
            ],
            'after' => [
                'description' => 'Nova descrição',
                'essential_parameters' => 'Novos parâmetros',
                'notes' => 'Atualizada',
                'process' => 'mig_mag',
                'revision' => 'Rev. 1',
                'rqps_id' => $otherRqps->id,
                'status' => 'superseded',
            ],
        ], $audit->diff);

        $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-DUP']);

        $duplicate = $this->asToken($token)->putJson("/api/eps/{$eps->id}", [
            'code' => 'EPS-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $foreignRqps = Rqps::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreign = $this->asToken($token)->putJson("/api/eps/{$eps->id}", [
            'rqps_id' => $foreignRqps->id,
        ]);
        $foreign->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('rqps_id', $foreign->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/eps/{$eps->id}", [
            'process' => 'invalid',
            'status' => 'invalid',
            'revision' => '',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'status', 'revision'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('eps-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/eps/{$eps->id}", ['revision' => 'Rev. 9'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('eps-delete')->plainTextToken;
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = $this->createEps($tenant, [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-DEL',
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Er,
            'description' => 'Descrição',
            'status' => DocumentStatus::Archived,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/eps/{$eps->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('eps', ['id' => $eps->id]);
        $this->assertDatabaseHas('eps', ['id' => $eps->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('eps', $audit->entity_type);
        $this->assertSame($eps->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('EPS-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/eps/{$eps->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/eps/{$eps->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/eps')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_destroy_returns_conflict_when_active_ieis_or_joints_exist(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('eps-delete-dependents')->plainTextToken;
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);

        $epsWithIeis = $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-WITH-IEIS']);
        $ieis = Ieis::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $epsWithIeis->id,
            'code' => 'IEIS-DEP-1',
        ]);

        $conflictIeis = $this->asToken($token)->deleteJson("/api/eps/{$epsWithIeis->id}");
        $conflictIeis->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.message', 'Não é possível excluir a EPS porque existem IEIS vinculadas.')
            ->assertJsonPath('error.details.dependents.ieis', 1);
        $this->assertNotSoftDeleted('eps', ['id' => $epsWithIeis->id]);

        $epsWithJoint = $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-WITH-JOINT']);
        Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $epsWithJoint->id,
        ]);

        $conflictJoint = $this->asToken($token)->deleteJson("/api/eps/{$epsWithJoint->id}");
        $conflictJoint->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.message', 'Não é possível excluir a EPS porque existem juntas vinculadas.')
            ->assertJsonPath('error.details.dependents.joints', 1);
        $this->assertNotSoftDeleted('eps', ['id' => $epsWithJoint->id]);

        $ieis->delete();
        $this->asToken($token)->deleteJson("/api/eps/{$epsWithIeis->id}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertSoftDeleted('eps', ['id' => $epsWithIeis->id]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_blocks_both_dependents_and_allows_after_soft_delete(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-BOTH']);

        $ieis = Ieis::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'code' => 'IEIS-BOTH',
        ]);
        $joint = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
        ]);

        $this->asToken($token)->deleteJson("/api/eps/{$eps->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.message', 'Não é possível excluir a EPS porque existem IEIS e juntas vinculadas.')
            ->assertJsonPath('error.details.dependents.ieis', 1)
            ->assertJsonPath('error.details.dependents.joints', 1);

        $ieis->delete();
        $joint->delete();

        $this->asToken($token)->deleteJson("/api/eps/{$eps->id}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertSoftDeleted('eps', ['id' => $eps->id]);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = $this->createEps($tenant, ['rqps_id' => $rqps->id, 'code' => 'EPS-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('eps-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/eps')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/eps/{$eps->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $eps->id);

        $this->asToken($viewerToken)->postJson('/api/eps', [
            'rqps_id' => $rqps->id,
            'code' => 'EPS-VIEWER',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/eps/{$eps->id}", ['revision' => 'Rev. 9'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/eps/{$eps->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('eps-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/eps', [
                'rqps_id' => $rqps->id,
                'code' => 'EPS-'.$role->value,
                'revision' => 'Rev. 0',
                'process' => 'tig',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('eps', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_references_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $rqpsA = Rqps::factory()->create(['tenant_id' => $tenantA->id]);
        $rqpsB = Rqps::factory()->create(['tenant_id' => $tenantB->id]);
        $epsA = $this->createEps($tenantA, ['rqps_id' => $rqpsA->id, 'code' => 'EPS-SAME']);
        $epsB = $this->createEps($tenantB, ['rqps_id' => $rqpsB->id, 'code' => 'EPS-OTHER']);

        $this->asToken($tokenA)->getJson('/api/eps')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $epsA->id);

        $this->asToken($tokenA)->getJson("/api/eps/{$epsB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/eps/{$epsB->id}", ['revision' => 'Rev. 9'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/eps/{$epsB->id}")->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/eps', [
            'rqps_id' => $rqpsB->id,
            'code' => 'EPS-SAME',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/eps', [
            'rqps_id' => $rqpsA->id,
            'code' => 'EPS-OTHER',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ])->assertCreated();

        // RQPS de outro tenant é rejeitada.
        $this->asToken($tokenA)->postJson('/api/eps', [
            'rqps_id' => $rqpsB->id,
            'code' => 'EPS-FOREIGN',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['rqps_id']]]);

        $this->assertDatabaseHas('eps', ['id' => $epsA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('eps', ['id' => $epsB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('eps', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('eps-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEps(Tenant $tenant, array $attributes = []): Eps
    {
        return Eps::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
