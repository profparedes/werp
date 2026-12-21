<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Inspector;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class InspectorCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_inspectors_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'expiration_date' => '2027-01-01',
        ];

        $this->getJson('/api/inspectors')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/inspectors', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/inspectors/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/inspectors/{$id}", ['name' => 'Inspetora'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/inspectors/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_inspectors_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createInspector($tenant, [
            'name' => 'Ana Souza',
            'certification_level' => InspectorCertificationLevel::Level1,
            'modality' => InspectionType::Evs,
            'registration_code' => 'SNQC-1-EVS-0001',
            'expiration_date' => '2026-01-15',
            'status' => InspectorStatus::Active,
        ]);
        $this->createInspector($tenant, [
            'name' => 'Bruno Lima',
            'certification_level' => InspectorCertificationLevel::Level2,
            'modality' => InspectionType::Rx,
            'registration_code' => 'SNQC-2-RX-0002',
            'expiration_date' => '2026-06-15',
            'status' => InspectorStatus::Expired,
        ]);
        $this->createInspector($tenant, [
            'name' => 'Carlos Rocha',
            'certification_level' => InspectorCertificationLevel::Level3,
            'modality' => InspectionType::Vt,
            'registration_code' => 'SNQC-3-VT-0003',
            'expiration_date' => '2027-01-15',
            'status' => InspectorStatus::Inactive,
        ]);

        $this->asToken($token)->getJson('/api/inspectors?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Ana Souza')
            ->assertJsonPath('data.1.name', 'Bruno Lima')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'name',
                        'certification_level',
                        'modality',
                        'registration_code',
                        'expiration_date',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/inspectors?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/inspectors?search=ana')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.registration_code', 'SNQC-1-EVS-0001');

        $this->asToken($token)->getJson('/api/inspectors?search=SNQC-2')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Bruno Lima');

        $this->asToken($token)->getJson('/api/inspectors?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/inspectors?certification_level=level_3')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/inspectors?modality=rx')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Bruno Lima');

        $this->asToken($token)->getJson('/api/inspectors?expiration_from=2026-02-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/inspectors?expiration_to=2026-02-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/inspectors?expiration_from=2026-01-01&expiration_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/inspectors?expiration_from=invalid&expiration_to=2026-02-30')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/inspectors?sort=expiration_date&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Carlos Rocha')
            ->assertJsonPath('data.2.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/inspectors?sort='.urlencode('name; DROP TABLE inspectors'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/inspectors?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $inspectorA = $this->createInspector($tenantA, [
            'name' => 'Inspetora A',
            'certification_level' => InspectorCertificationLevel::Level2,
            'modality' => InspectionType::Us,
            'registration_code' => 'SNQC-2-US-A',
            'expiration_date' => '2027-03-01',
            'status' => InspectorStatus::Active,
        ]);
        $inspectorB = $this->createInspector($tenantB, ['name' => 'Inspetor B']);

        $this->asToken($tokenA)->getJson("/api/inspectors/{$inspectorA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $inspectorA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.name', 'Inspetora A')
            ->assertJsonPath('data.certification_level', 'level_2')
            ->assertJsonPath('data.modality', 'us')
            ->assertJsonPath('data.registration_code', 'SNQC-2-US-A')
            ->assertJsonPath('data.expiration_date', '2027-03-01')
            ->assertJsonPath('data.status', 'active');

        $this->asToken($tokenA)->getJson('/api/inspectors/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/inspectors/{$inspectorB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $inspectorA->delete();

        $this->asToken($tokenA)->getJson("/api/inspectors/{$inspectorA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_inspector_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('inspectors-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'name' => 'Camila Rocha',
            'certification_level' => 'level_2',
            'modality' => 'rx',
            'registration_code' => 'SNQC-2-RX-0451',
            'expiration_date' => '2027-06-30',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/inspectors', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Camila Rocha')
            ->assertJsonPath('data.certification_level', 'level_2')
            ->assertJsonPath('data.modality', 'rx')
            ->assertJsonPath('data.registration_code', 'SNQC-2-RX-0451')
            ->assertJsonPath('data.expiration_date', '2027-06-30')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $inspectorId = $response->json('data.id');

        $this->assertDatabaseHas('inspectors', [
            'id' => $inspectorId,
            'tenant_id' => $tenant->id,
            'name' => 'Camila Rocha',
            'certification_level' => 'level_2',
            'modality' => 'rx',
            'expiration_date' => '2027-06-30',
        ]);
        $this->assertDatabaseMissing('inspectors', [
            'id' => $inspectorId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('inspectors', $audit->entity_type);
        $this->assertSame($inspectorId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'certification_level' => 'level_2',
                'expiration_date' => '2027-06-30',
                'modality' => 'rx',
                'name' => 'Camila Rocha',
                'notes' => 'Observação',
                'registration_code' => 'SNQC-2-RX-0451',
                'status' => 'active',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_dates_and_registration_format(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/inspectors', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));
        $this->assertArrayHasKey('certification_level', $empty->json('error.details'));
        $this->assertArrayHasKey('expiration_date', $empty->json('error.details'));

        $invalidLevel = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_9',
            'expiration_date' => '2027-01-01',
        ]);
        $invalidLevel->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('certification_level', $invalidLevel->json('error.details'));

        $invalidModality = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'modality' => 'invalid',
            'expiration_date' => '2027-01-01',
        ]);
        $invalidModality->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('modality', $invalidModality->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'expiration_date' => '2027-01-01',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $invalidDateFormat = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'expiration_date' => '01/01/2027',
        ]);
        $invalidDateFormat->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidDateFormat->json('error.details'));

        $invalidCalendarDate = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'expiration_date' => '2027-02-30',
        ]);
        $invalidCalendarDate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidCalendarDate->json('error.details'));

        $invalidRegistration = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetora',
            'certification_level' => 'level_1',
            'registration_code' => 'SNQC!123',
            'expiration_date' => '2027-01-01',
        ]);
        $invalidRegistration->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('registration_code', $invalidRegistration->json('error.details'));

        $this->assertDatabaseCount('inspectors', 0);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/inspectors', [
            'name' => 'Inspetor Mínimo',
            'certification_level' => 'level_1',
            'expiration_date' => '2027-01-01',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.modality', null)
            ->assertJsonPath('data.registration_code', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_validates_payload(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('inspectors-update')->plainTextToken;

        $inspector = $this->createInspector($tenant, [
            'name' => 'Nome Antigo',
            'certification_level' => InspectorCertificationLevel::Level1,
            'modality' => InspectionType::Evs,
            'registration_code' => 'SNQC-1-EVS-0001',
            'expiration_date' => '2027-01-01',
            'status' => InspectorStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/inspectors/{$inspector->id}", [
            'name' => 'Nome Novo',
            'certification_level' => 'level_2',
            'modality' => 'rx',
            'status' => 'inactive',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $inspector->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.certification_level', 'level_2')
            ->assertJsonPath('data.modality', 'rx')
            ->assertJsonPath('data.status', 'inactive');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('inspectors', $audit->entity_type);
        $this->assertSame($inspector->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'certification_level' => 'level_1',
                'modality' => 'evs',
                'name' => 'Nome Antigo',
                'status' => 'active',
            ],
            'after' => [
                'certification_level' => 'level_2',
                'modality' => 'rx',
                'name' => 'Nome Novo',
                'status' => 'inactive',
            ],
        ], $audit->diff);

        $invalid = $this->asToken($token)->putJson("/api/inspectors/{$inspector->id}", [
            'certification_level' => 'invalid',
            'modality' => 'invalid',
            'expiration_date' => '2027-02-30',
            'status' => 'invalid',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['certification_level', 'modality', 'expiration_date', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('inspectors-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/inspectors/{$inspector->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('inspectors', [
            'id' => $inspector->id,
            'name' => 'Nome Novo',
            'certification_level' => 'level_2',
            'modality' => 'rx',
            'status' => 'inactive',
        ]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('inspectors-delete')->plainTextToken;

        $inspector = $this->createInspector($tenant, [
            'name' => 'Inspetora a excluir',
            'certification_level' => InspectorCertificationLevel::Level3,
            'modality' => InspectionType::Vt,
            'registration_code' => 'SNQC-3-VT-DEL',
            'expiration_date' => '2027-12-31',
            'status' => InspectorStatus::Inactive,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/inspectors/{$inspector->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('inspectors', ['id' => $inspector->id]);
        $this->assertDatabaseHas('inspectors', ['id' => $inspector->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('inspectors', $audit->entity_type);
        $this->assertSame($inspector->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'certification_level' => 'level_3',
                'expiration_date' => '2027-12-31',
                'modality' => 'vt',
                'name' => 'Inspetora a excluir',
                'notes' => 'Observação',
                'registration_code' => 'SNQC-3-VT-DEL',
                'status' => 'inactive',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/inspectors/{$inspector->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/inspectors/{$inspector->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/inspectors')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $inspector = $this->createInspector($tenant, ['name' => 'Inspetor Base']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('inspectors-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/inspectors')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/inspectors/{$inspector->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $inspector->id);

        $this->asToken($viewerToken)->postJson('/api/inspectors', [
            'name' => 'Sem permissão',
            'certification_level' => 'level_1',
            'expiration_date' => '2027-01-01',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/inspectors/{$inspector->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/inspectors/{$inspector->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('inspectors-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/inspectors', [
                'name' => 'Inspetor '.$role->value,
                'certification_level' => 'level_1',
                'expiration_date' => '2027-01-01',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('inspectors', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_reads_and_writes(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $inspectorA = $this->createInspector($tenantA, ['name' => 'Inspetor A']);
        $inspectorB = $this->createInspector($tenantB, ['name' => 'Inspetor B']);

        $this->asToken($tokenA)->getJson('/api/inspectors')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inspectorA->id);

        $this->asToken($tokenA)->getJson("/api/inspectors/{$inspectorB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/inspectors/{$inspectorB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/inspectors/{$inspectorB->id}")
            ->assertNotFound();

        $this->asToken($tokenB)->getJson('/api/inspectors')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inspectorB->id);

        $this->assertDatabaseHas('inspectors', ['id' => $inspectorB->id, 'name' => 'Inspetor B']);
        $this->assertDatabaseCount('audit_log', 0);
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('inspectors-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createInspector(Tenant $tenant, array $attributes = []): Inspector
    {
        return Inspector::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
