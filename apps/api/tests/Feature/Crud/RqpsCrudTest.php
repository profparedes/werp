<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\DocumentStatus;
use App\Enums\UserRole;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Models\AuditLog;
use App\Models\Eps;
use App\Models\Rqps;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class RqpsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_rqps_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'code' => 'RQPS-001/2026',
            'title' => 'Qualificação TIG',
            'process' => 'tig',
            'issue_date' => '2026-01-10',
        ];

        $this->getJson('/api/rqps')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/rqps', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/rqps/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/rqps/{$id}", ['title' => 'Outro'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/rqps/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_rqps_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createRqps($tenant, [
            'code' => 'RQPS-003/2026',
            'title' => 'Soldagem TIG em inox',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'issue_date' => '2026-01-10',
            'expiration_date' => '2026-06-10',
            'status' => DocumentStatus::Active,
        ]);
        $this->createRqps($tenant, [
            'code' => 'RQPS-001/2026',
            'title' => 'Soldagem MIG/MAG estrutural',
            'process' => WeldingProcess::MigMag,
            'standard' => WeldingStandard::AwsD11,
            'issue_date' => '2026-02-10',
            'expiration_date' => '2027-02-10',
            'status' => DocumentStatus::Superseded,
        ]);
        $this->createRqps($tenant, [
            'code' => 'RQPS-002/2026',
            'title' => 'Soldagem com eletrodo revestido',
            'process' => WeldingProcess::Er,
            'standard' => WeldingStandard::Iso9606,
            'issue_date' => '2026-03-10',
            'expiration_date' => '2026-12-10',
            'status' => DocumentStatus::Archived,
        ]);

        $this->asToken($token)->getJson('/api/rqps?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'RQPS-001/2026')
            ->assertJsonPath('data.1.code', 'RQPS-002/2026')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'code',
                        'title',
                        'process',
                        'standard',
                        'thickness_range',
                        'revision',
                        'issue_date',
                        'expiration_date',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/rqps?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'RQPS-003/2026');

        $this->asToken($token)->getJson('/api/rqps?search=estrutural')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQPS-001/2026');

        $this->asToken($token)->getJson('/api/rqps?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.process', 'er');

        $this->asToken($token)->getJson('/api/rqps?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQPS-003/2026');

        $this->asToken($token)->getJson('/api/rqps?process=mig_mag')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->asToken($token)->getJson('/api/rqps?standard=asme_ix')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->asToken($token)->getJson('/api/rqps?expiration_from=2026-07-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/rqps?expiration_to=2026-07-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQPS-003/2026');

        $this->asToken($token)->getJson('/api/rqps?expiration_from=invalid')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/rqps?sort=expiration_date&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'RQPS-001/2026')
            ->assertJsonPath('data.2.code', 'RQPS-003/2026');

        $this->asToken($token)->getJson('/api/rqps?sort='.urlencode('title; DROP TABLE rqps'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'RQPS-001/2026');

        $this->asToken($token)->getJson('/api/rqps?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $rqpsA = $this->createRqps($tenantA, [
            'code' => 'RQPS-A/2026',
            'title' => 'Título A',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'thickness_range' => '3,0 a 12,7 mm',
            'revision' => 'Rev. 2',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
            'status' => DocumentStatus::Active,
            'notes' => 'Observação',
        ]);
        $rqpsB = $this->createRqps($tenantB, ['code' => 'RQPS-B/2026']);

        $this->asToken($tokenA)->getJson("/api/rqps/{$rqpsA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rqpsA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.code', 'RQPS-A/2026')
            ->assertJsonPath('data.title', 'Título A')
            ->assertJsonPath('data.process', 'tig')
            ->assertJsonPath('data.standard', 'asme_ix')
            ->assertJsonPath('data.thickness_range', '3,0 a 12,7 mm')
            ->assertJsonPath('data.revision', 'Rev. 2')
            ->assertJsonPath('data.issue_date', '2026-01-10')
            ->assertJsonPath('data.expiration_date', '2027-01-10')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $this->asToken($tokenA)->getJson('/api/rqps/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/rqps/{$rqpsB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $rqpsA->delete();

        $this->asToken($tokenA)->getJson("/api/rqps/{$rqpsA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_rqps_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('rqps-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'code' => 'RQPS-100/2026',
            'title' => 'Qualificação TIG em aço carbono',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'thickness_range' => '3,0 a 12,7 mm',
            'revision' => 'Rev. 1',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/rqps', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.code', 'RQPS-100/2026')
            ->assertJsonPath('data.title', 'Qualificação TIG em aço carbono')
            ->assertJsonPath('data.process', 'tig')
            ->assertJsonPath('data.standard', 'asme_ix')
            ->assertJsonPath('data.thickness_range', '3,0 a 12,7 mm')
            ->assertJsonPath('data.revision', 'Rev. 1')
            ->assertJsonPath('data.issue_date', '2026-01-10')
            ->assertJsonPath('data.expiration_date', '2027-01-10')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $rqpsId = $response->json('data.id');

        $this->assertDatabaseHas('rqps', [
            'id' => $rqpsId,
            'tenant_id' => $tenant->id,
            'code' => 'RQPS-100/2026',
            'process' => 'tig',
        ]);
        $this->assertDatabaseMissing('rqps', [
            'id' => $rqpsId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('rqps', $audit->entity_type);
        $this->assertSame($rqpsId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'RQPS-100/2026',
                'expiration_date' => '2027-01-10',
                'issue_date' => '2026-01-10',
                'notes' => 'Observação',
                'process' => 'tig',
                'revision' => 'Rev. 1',
                'standard' => 'asme_ix',
                'status' => 'active',
                'thickness_range' => '3,0 a 12,7 mm',
                'title' => 'Qualificação TIG em aço carbono',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_dates_and_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/rqps', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['code', 'title', 'process', 'issue_date'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidEnums = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-INV',
            'title' => 'Inválida',
            'process' => 'laser',
            'standard' => 'invalid_standard',
            'status' => 'expired',
            'issue_date' => '2026-01-10',
        ]);
        $invalidEnums->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'standard', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalidEnums->json('error.details'));
        }

        $invalidDates = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-DATE',
            'title' => 'Datas inválidas',
            'process' => 'tig',
            'issue_date' => '2026-03-01',
            'expiration_date' => '2026-02-01',
        ]);
        $invalidDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidDates->json('error.details'));

        $invalidCalendarDate = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-DATE2',
            'title' => 'Data inválida',
            'process' => 'tig',
            'issue_date' => '2026-02-30',
        ]);
        $invalidCalendarDate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('issue_date', $invalidCalendarDate->json('error.details'));

        $this->createRqps($tenant, ['code' => 'RQPS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-DUP',
            'title' => 'Duplicada',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createRqps($tenant, ['code' => 'RQPS-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-SOFT',
            'title' => 'Reutilizando código',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('rqps', 2);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/rqps', [
            'code' => 'RQPS-MIN',
            'title' => 'RQPS mínima',
            'process' => 'fcaw',
            'issue_date' => '2026-01-01',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.standard', null)
            ->assertJsonPath('data.thickness_range', null)
            ->assertJsonPath('data.revision', null)
            ->assertJsonPath('data.expiration_date', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('rqps-update')->plainTextToken;

        $rqps = $this->createRqps($tenant, [
            'code' => 'RQPS-OLD',
            'title' => 'Título antigo',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'revision' => 'Rev. 1',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
            'status' => DocumentStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'code' => 'RQPS-OLD',
            'title' => 'Título novo',
            'process' => 'mig_mag',
            'standard' => 'aws_d1_1',
            'revision' => 'Rev. 2',
            'status' => 'superseded',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $rqps->id)
            ->assertJsonPath('data.code', 'RQPS-OLD')
            ->assertJsonPath('data.title', 'Título novo')
            ->assertJsonPath('data.process', 'mig_mag')
            ->assertJsonPath('data.standard', 'aws_d1_1')
            ->assertJsonPath('data.revision', 'Rev. 2')
            ->assertJsonPath('data.status', 'superseded')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('rqps', $audit->entity_type);
        $this->assertSame($rqps->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'notes' => null,
                'process' => 'tig',
                'revision' => 'Rev. 1',
                'standard' => 'asme_ix',
                'status' => 'active',
                'title' => 'Título antigo',
            ],
            'after' => [
                'notes' => 'Atualizada',
                'process' => 'mig_mag',
                'revision' => 'Rev. 2',
                'standard' => 'aws_d1_1',
                'status' => 'superseded',
                'title' => 'Título novo',
            ],
        ], $audit->diff);

        $this->createRqps($tenant, ['code' => 'RQPS-DUP']);

        $duplicate = $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'code' => 'RQPS-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'process' => 'invalid',
            'standard' => 'invalid',
            'status' => 'invalid',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'standard', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('rqps-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/rqps/{$rqps->id}", ['title' => 'Sem permissão'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_update_keeps_dates_coherent_with_the_stored_record_and_allows_clearing_expiration(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $rqps = $this->createRqps($tenant, [
            'issue_date' => '2026-03-01',
            'expiration_date' => '2027-03-01',
        ]);

        $invalidExpiration = $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'expiration_date' => '2026-02-01',
        ]);
        $invalidExpiration->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidExpiration->json('error.details'));

        $invalidIssue = $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'issue_date' => '2027-04-01',
        ]);
        $invalidIssue->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidIssue->json('error.details'));

        $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'issue_date' => '2026-03-15',
            'expiration_date' => '2027-03-15',
        ])->assertOk()
            ->assertJsonPath('data.issue_date', '2026-03-15')
            ->assertJsonPath('data.expiration_date', '2027-03-15');

        $this->asToken($token)->putJson("/api/rqps/{$rqps->id}", [
            'expiration_date' => null,
        ])->assertOk()
            ->assertJsonPath('data.expiration_date', null);

        $this->assertDatabaseHas('rqps', [
            'id' => $rqps->id,
            'expiration_date' => null,
        ]);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('rqps-delete')->plainTextToken;
        $rqps = $this->createRqps($tenant, [
            'code' => 'RQPS-DEL',
            'title' => 'A excluir',
            'process' => WeldingProcess::Er,
            'standard' => WeldingStandard::AsmeIx,
            'revision' => 'Rev. 0',
            'issue_date' => '2026-02-01',
            'expiration_date' => '2027-02-01',
            'status' => DocumentStatus::Archived,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/rqps/{$rqps->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('rqps', ['id' => $rqps->id]);
        $this->assertDatabaseHas('rqps', ['id' => $rqps->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('rqps', $audit->entity_type);
        $this->assertSame($rqps->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('RQPS-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/rqps/{$rqps->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/rqps/{$rqps->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/rqps')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_destroy_returns_conflict_when_active_eps_exists_and_allows_after_soft_delete(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('rqps-delete-dependents')->plainTextToken;
        $rqps = $this->createRqps($tenant, ['code' => 'RQPS-WITH-EPS']);

        $eps = Eps::factory()->create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
            'code' => 'EPS-DEP-1',
        ]);

        $conflict = $this->asToken($token)->deleteJson("/api/rqps/{$rqps->id}");

        $conflict->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.message', 'Não é possível excluir a RQPS porque existem EPS vinculadas.')
            ->assertJsonPath('error.details.dependents.eps', 1);

        $this->assertNotSoftDeleted('rqps', ['id' => $rqps->id]);
        $this->assertDatabaseCount('audit_log', 0);

        $eps->delete();

        $this->asToken($token)->deleteJson("/api/rqps/{$rqps->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('rqps', ['id' => $rqps->id]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $rqps = $this->createRqps($tenant, ['code' => 'RQPS-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('rqps-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/rqps')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/rqps/{$rqps->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rqps->id);

        $this->asToken($viewerToken)->postJson('/api/rqps', [
            'code' => 'RQPS-VIEWER',
            'title' => 'Sem permissão',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/rqps/{$rqps->id}", ['title' => 'Sem permissão'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/rqps/{$rqps->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('rqps-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/rqps', [
                'code' => 'RQPS-'.$role->value,
                'title' => 'RQPS '.$role->value,
                'process' => 'tig',
                'issue_date' => '2026-01-01',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('rqps', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $rqpsA = $this->createRqps($tenantA, ['code' => 'RQPS-SAME']);
        $rqpsB = $this->createRqps($tenantB, ['code' => 'RQPS-OTHER']);

        $this->asToken($tokenA)->getJson('/api/rqps')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rqpsA->id);

        $this->asToken($tokenA)->getJson("/api/rqps/{$rqpsB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/rqps/{$rqpsB->id}", ['title' => 'Invasão'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/rqps/{$rqpsB->id}")->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/rqps', [
            'code' => 'RQPS-SAME',
            'title' => 'Mesmo código em outro tenant',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/rqps', [
            'code' => 'RQPS-OTHER',
            'title' => 'Outra RQPS no tenant A',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ])->assertCreated();

        $this->assertDatabaseHas('rqps', ['id' => $rqpsA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('rqps', ['id' => $rqpsB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('rqps', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('rqps-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRqps(Tenant $tenant, array $attributes = []): Rqps
    {
        return Rqps::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
