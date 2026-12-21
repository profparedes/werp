<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\RqsStatus;
use App\Enums\UserRole;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Models\AuditLog;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Welder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class RqsCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_rqs_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'welder_id' => (string) Str::uuid(),
            'code' => 'RQS-001/2026',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
        ];

        $this->getJson('/api/rqs')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/rqs', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/rqs/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/rqs/{$id}", ['code' => 'RQS-002/2026'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/rqs/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_rqs_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $welderA = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $welderB = Welder::factory()->create(['tenant_id' => $tenant->id]);

        $this->createRqs($tenant, [
            'welder_id' => $welderA->id,
            'code' => 'RQS-003/2026',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'position' => WeldingPosition::G6,
            'issue_date' => '2026-01-10',
            'expiration_date' => '2026-06-10',
            'status' => RqsStatus::Active,
        ]);
        $this->createRqs($tenant, [
            'welder_id' => $welderB->id,
            'code' => 'RQS-001/2026',
            'process' => WeldingProcess::Er,
            'standard' => WeldingStandard::AwsD11,
            'position' => WeldingPosition::G3,
            'issue_date' => '2026-02-10',
            'expiration_date' => '2027-02-10',
            'status' => RqsStatus::Suspended,
        ]);
        $this->createRqs($tenant, [
            'welder_id' => $welderA->id,
            'code' => 'RQS-002/2026',
            'process' => WeldingProcess::MigMag,
            'standard' => WeldingStandard::Iso9606,
            'position' => WeldingPosition::G2,
            'issue_date' => '2026-03-10',
            'expiration_date' => '2026-12-10',
            'status' => RqsStatus::Expired,
        ]);

        $this->asToken($token)->getJson('/api/rqs?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'RQS-001/2026')
            ->assertJsonPath('data.1.code', 'RQS-002/2026')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'welder_id',
                        'code',
                        'process',
                        'standard',
                        'position',
                        'thickness_range',
                        'diameter_range',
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

        $this->asToken($token)->getJson('/api/rqs?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'RQS-003/2026');

        $this->asToken($token)->getJson('/api/rqs?search=002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.process', 'mig_mag');

        $this->asToken($token)->getJson("/api/rqs?welder_id={$welderA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson("/api/rqs?welder_id={$welderB->id}&status=suspended")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQS-001/2026');

        $this->asToken($token)->getJson('/api/rqs?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQS-003/2026');

        $this->asToken($token)->getJson('/api/rqs?process=tig')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQS-003/2026');

        $this->asToken($token)->getJson('/api/rqs?expiration_from=2026-07-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/rqs?expiration_to=2026-07-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'RQS-003/2026');

        $this->asToken($token)->getJson('/api/rqs?expiration_from=2026-01-01&expiration_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/rqs?expiration_from=invalid&expiration_to=2026-02-30')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/rqs?sort=expiration_date&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'RQS-001/2026')
            ->assertJsonPath('data.2.code', 'RQS-003/2026');

        $this->asToken($token)->getJson('/api/rqs?sort='.urlencode('code; DROP TABLE rqs'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'RQS-001/2026');

        $this->asToken($token)->getJson('/api/rqs?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $rqsA = $this->createRqs($tenantA, [
            'code' => 'RQS-A/2026',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'position' => WeldingPosition::G6,
            'thickness_range' => '3,0 a 12,7 mm',
            'diameter_range' => '25,4 a 168,3 mm',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
            'status' => RqsStatus::Active,
            'notes' => 'Observação',
        ]);
        $rqsB = $this->createRqs($tenantB, ['code' => 'RQS-B/2026']);

        $this->asToken($tokenA)->getJson("/api/rqs/{$rqsA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rqsA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.welder_id', $rqsA->welder_id)
            ->assertJsonPath('data.code', 'RQS-A/2026')
            ->assertJsonPath('data.process', 'tig')
            ->assertJsonPath('data.standard', 'asme_ix')
            ->assertJsonPath('data.position', '6g')
            ->assertJsonPath('data.thickness_range', '3,0 a 12,7 mm')
            ->assertJsonPath('data.diameter_range', '25,4 a 168,3 mm')
            ->assertJsonPath('data.issue_date', '2026-01-10')
            ->assertJsonPath('data.expiration_date', '2027-01-10')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $this->asToken($tokenA)->getJson('/api/rqs/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/rqs/{$rqsB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $rqsA->delete();

        $this->asToken($tokenA)->getJson("/api/rqs/{$rqsA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_rqs_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('rqs-store')->plainTextToken;
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'welder_id' => $welder->id,
            'code' => 'RQS-100/2026',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'position' => '6g',
            'thickness_range' => '3,0 a 12,7 mm',
            'diameter_range' => '25,4 a 168,3 mm',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/rqs', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.welder_id', $welder->id)
            ->assertJsonPath('data.code', 'RQS-100/2026')
            ->assertJsonPath('data.process', 'tig')
            ->assertJsonPath('data.standard', 'asme_ix')
            ->assertJsonPath('data.position', '6g')
            ->assertJsonPath('data.thickness_range', '3,0 a 12,7 mm')
            ->assertJsonPath('data.diameter_range', '25,4 a 168,3 mm')
            ->assertJsonPath('data.issue_date', '2026-01-10')
            ->assertJsonPath('data.expiration_date', '2027-01-10')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $rqsId = $response->json('data.id');

        $this->assertDatabaseHas('rqs', [
            'id' => $rqsId,
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
            'code' => 'RQS-100/2026',
            'process' => 'tig',
        ]);
        $this->assertDatabaseMissing('rqs', [
            'id' => $rqsId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('rqs', $audit->entity_type);
        $this->assertSame($rqsId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'RQS-100/2026',
                'diameter_range' => '25,4 a 168,3 mm',
                'expiration_date' => '2027-01-10',
                'issue_date' => '2026-01-10',
                'notes' => 'Observação',
                'position' => '6g',
                'process' => 'tig',
                'standard' => 'asme_ix',
                'status' => 'active',
                'thickness_range' => '3,0 a 12,7 mm',
                'welder_id' => $welder->id,
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_dates_welder_and_code_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);

        $empty = $this->asToken($token)->postJson('/api/rqs', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach ([
            'welder_id',
            'code',
            'process',
            'standard',
            'issue_date',
            'expiration_date',
        ] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidEnums = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-INV',
            'process' => 'laser',
            'standard' => 'other_standard',
            'position' => '7g',
            'status' => 'invalid',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2027-01-10',
        ]);
        $invalidEnums->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'standard', 'position', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalidEnums->json('error.details'));
        }

        $invalidDates = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-DATE',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-03-01',
            'expiration_date' => '2026-02-01',
        ]);
        $invalidDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidDates->json('error.details'));

        $invalidCalendarDate = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-DATE2',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2026-02-30',
        ]);
        $invalidCalendarDate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidCalendarDate->json('error.details'));

        // Soldador de outro tenant não é aceito.
        $otherWelder = Welder::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreignWelder = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $otherWelder->id,
            'code' => 'RQS-FOREIGN',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);
        $foreignWelder->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('welder_id', $foreignWelder->json('error.details'));

        // Soldador soft-deleted não é aceito.
        $deletedWelder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $deletedWelder->delete();
        $deletedWelderResponse = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $deletedWelder->id,
            'code' => 'RQS-DELETED-WELDER',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);
        $deletedWelderResponse->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('welder_id', $deletedWelderResponse->json('error.details'));

        // Código único por tenant, incluindo soft-deleted.
        $this->createRqs($tenant, ['code' => 'RQS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-DUP',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $softDeleted = $this->createRqs($tenant, ['code' => 'RQS-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-SOFT',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('rqs', 2);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-MIN',
            'process' => 'er',
            'standard' => 'aws_d1_1',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.position', null)
            ->assertJsonPath('data.thickness_range', null)
            ->assertJsonPath('data.diameter_range', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_code(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('rqs-update')->plainTextToken;

        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $otherWelder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = $this->createRqs($tenant, [
            'welder_id' => $welder->id,
            'code' => 'RQS-OLD',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'position' => WeldingPosition::G6,
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
            'status' => RqsStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'welder_id' => $otherWelder->id,
            'code' => 'RQS-OLD',
            'process' => 'mig_mag',
            'standard' => 'aws_d1_1',
            'position' => '3g',
            'status' => 'suspended',
            'notes' => 'Atualizada',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $rqs->id)
            ->assertJsonPath('data.welder_id', $otherWelder->id)
            ->assertJsonPath('data.code', 'RQS-OLD')
            ->assertJsonPath('data.process', 'mig_mag')
            ->assertJsonPath('data.standard', 'aws_d1_1')
            ->assertJsonPath('data.position', '3g')
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.notes', 'Atualizada');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('rqs', $audit->entity_type);
        $this->assertSame($rqs->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'notes' => null,
                'position' => '6g',
                'process' => 'tig',
                'standard' => 'asme_ix',
                'status' => 'active',
                'welder_id' => $welder->id,
            ],
            'after' => [
                'notes' => 'Atualizada',
                'position' => '3g',
                'process' => 'mig_mag',
                'standard' => 'aws_d1_1',
                'status' => 'suspended',
                'welder_id' => $otherWelder->id,
            ],
        ], $audit->diff);

        $this->createRqs($tenant, ['code' => 'RQS-DUP']);

        $duplicate = $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'code' => 'RQS-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'process' => 'invalid',
            'standard' => 'invalid',
            'position' => 'invalid',
            'status' => 'invalid',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['process', 'standard', 'position', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('rqs-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/rqs/{$rqs->id}", ['code' => 'RQS-NO'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_update_keeps_dates_coherent_with_the_stored_record(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $rqs = $this->createRqs($tenant, [
            'issue_date' => '2026-03-01',
            'expiration_date' => '2027-03-01',
        ]);

        $invalidExpiration = $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'expiration_date' => '2026-02-01',
        ]);
        $invalidExpiration->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidExpiration->json('error.details'));

        $invalidIssue = $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'issue_date' => '2027-04-01',
        ]);
        $invalidIssue->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidIssue->json('error.details'));

        $this->asToken($token)->putJson("/api/rqs/{$rqs->id}", [
            'issue_date' => '2026-03-15',
            'expiration_date' => '2027-03-15',
        ])->assertOk()
            ->assertJsonPath('data.issue_date', '2026-03-15')
            ->assertJsonPath('data.expiration_date', '2027-03-15');
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('rqs-delete')->plainTextToken;
        $rqs = $this->createRqs($tenant, [
            'code' => 'RQS-DEL',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'position' => WeldingPosition::G6,
            'issue_date' => '2026-02-01',
            'expiration_date' => '2027-02-01',
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/rqs/{$rqs->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('rqs', ['id' => $rqs->id]);
        $this->assertDatabaseHas('rqs', ['id' => $rqs->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('rqs', $audit->entity_type);
        $this->assertSame($rqs->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('RQS-DEL', $audit->diff['before']['code']);
        $this->assertNull($audit->diff['after']);

        $this->asToken($token)->getJson("/api/rqs/{$rqs->id}")->assertNotFound();
        $this->asToken($token)->deleteJson("/api/rqs/{$rqs->id}")->assertNotFound();
        $this->asToken($token)->getJson('/api/rqs')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = $this->createRqs($tenant, ['welder_id' => $welder->id, 'code' => 'RQS-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('rqs-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/rqs')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/rqs/{$rqs->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rqs->id);

        $this->asToken($viewerToken)->postJson('/api/rqs', [
            'welder_id' => $welder->id,
            'code' => 'RQS-VIEWER',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/rqs/{$rqs->id}", ['code' => 'RQS-NO'])
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/rqs/{$rqs->id}")
            ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('rqs-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/rqs', [
                'welder_id' => $welder->id,
                'code' => 'RQS-'.$role->value,
                'process' => 'tig',
                'standard' => 'asme_ix',
                'issue_date' => '2026-01-01',
                'expiration_date' => '2027-01-01',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('rqs', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_references_and_code_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $welderA = Welder::factory()->create(['tenant_id' => $tenantA->id]);
        $welderB = Welder::factory()->create(['tenant_id' => $tenantB->id]);
        $rqsA = $this->createRqs($tenantA, ['welder_id' => $welderA->id, 'code' => 'RQS-SAME']);
        $rqsB = $this->createRqs($tenantB, ['welder_id' => $welderB->id, 'code' => 'RQS-OTHER']);

        $this->asToken($tokenA)->getJson('/api/rqs')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rqsA->id);

        $this->asToken($tokenA)->getJson("/api/rqs/{$rqsB->id}")->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/rqs/{$rqsB->id}", ['code' => 'INVASAO'])->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/rqs/{$rqsB->id}")->assertNotFound();

        // O mesmo código é permitido em outro tenant (unicidade por tenant).
        $this->asToken($tokenB)->postJson('/api/rqs', [
            'welder_id' => $welderB->id,
            'code' => 'RQS-SAME',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/rqs', [
            'welder_id' => $welderA->id,
            'code' => 'RQS-OTHER',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ])->assertCreated();

        // Referência de soldador de outro tenant é rejeitada.
        $this->asToken($tokenA)->postJson('/api/rqs', [
            'welder_id' => $welderB->id,
            'code' => 'RQS-FOREIGN',
            'process' => 'tig',
            'standard' => 'asme_ix',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['welder_id']]]);

        $this->assertDatabaseHas('rqs', ['id' => $rqsA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('rqs', ['id' => $rqsB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('rqs', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('rqs-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRqs(Tenant $tenant, array $attributes = []): Rqs
    {
        return Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
