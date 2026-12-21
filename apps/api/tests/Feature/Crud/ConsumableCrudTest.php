<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Consumable;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsumableCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumables_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'name' => 'Eletrodo E7018',
            'type' => 'electrode',
        ];

        $this->getJson('/api/consumables')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/consumables', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/consumables/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/consumables/{$id}", ['name' => 'Eletrodo'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/consumables/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_consumables_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createConsumable($tenant, [
            'name' => 'Arame MIG ER70S-6',
            'type' => ConsumableType::Wire,
            'aws_classification' => 'ER70S-6',
            'batch_number' => 'LOTE-001',
            'certificate_number' => 'CERT-001',
            'expiration_date' => '2026-05-01',
            'status' => ConsumableStatus::Available,
        ]);
        $this->createConsumable($tenant, [
            'name' => 'Eletrodo E7018',
            'type' => ConsumableType::Electrode,
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-002',
            'certificate_number' => 'CERT-002',
            'expiration_date' => '2026-12-01',
            'status' => ConsumableStatus::Available,
        ]);
        $this->createConsumable($tenant, [
            'name' => 'Gás de Proteção Argônio',
            'type' => ConsumableType::Gas,
            'aws_classification' => null,
            'batch_number' => 'LOTE-GAS',
            'certificate_number' => null,
            'expiration_date' => '2027-06-01',
            'status' => ConsumableStatus::Expired,
        ]);

        $this->asToken($token)->getJson('/api/consumables?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Arame MIG ER70S-6')
            ->assertJsonPath('data.1.name', 'Eletrodo E7018')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'name',
                        'type',
                        'aws_classification',
                        'batch_number',
                        'certificate_number',
                        'expiration_date',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/consumables?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Gás de Proteção Argônio');

        $this->asToken($token)->getJson('/api/consumables?search=eletrodo')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.batch_number', 'LOTE-002');

        $this->asToken($token)->getJson('/api/consumables?search=ER70S')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'wire');

        $this->asToken($token)->getJson('/api/consumables?search=LOTE-GAS')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Gás de Proteção Argônio');

        $this->asToken($token)->getJson('/api/consumables?search=CERT-002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Eletrodo E7018');

        $this->asToken($token)->getJson('/api/consumables?type=electrode')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Eletrodo E7018');

        $this->asToken($token)->getJson('/api/consumables?status=available')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/consumables?type=gas&status=expired')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Gás de Proteção Argônio');

        $this->asToken($token)->getJson('/api/consumables?expiration_from=2026-06-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/consumables?expiration_to=2026-06-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Arame MIG ER70S-6');

        $this->asToken($token)->getJson('/api/consumables?expiration_from=2026-01-01&expiration_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/consumables?expiration_from=invalid&expiration_to=2026-02-30')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/consumables?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Gás de Proteção Argônio')
            ->assertJsonPath('data.2.name', 'Arame MIG ER70S-6');

        $this->asToken($token)->getJson('/api/consumables?sort=expiration_date&direction=asc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Arame MIG ER70S-6');

        $this->asToken($token)->getJson('/api/consumables?sort='.urlencode('name; DROP TABLE consumables'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Arame MIG ER70S-6');

        $this->asToken($token)->getJson('/api/consumables?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $consumableA = $this->createConsumable($tenantA, [
            'name' => 'Eletrodo E7018',
            'type' => ConsumableType::Electrode,
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-A',
            'certificate_number' => 'CERT-A',
            'expiration_date' => '2027-01-15',
            'status' => ConsumableStatus::Available,
        ]);
        $consumableB = $this->createConsumable($tenantB, ['name' => 'Consumível B']);

        $this->asToken($tokenA)->getJson("/api/consumables/{$consumableA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $consumableA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.name', 'Eletrodo E7018')
            ->assertJsonPath('data.type', 'electrode')
            ->assertJsonPath('data.aws_classification', 'E7018')
            ->assertJsonPath('data.batch_number', 'LOTE-A')
            ->assertJsonPath('data.certificate_number', 'CERT-A')
            ->assertJsonPath('data.expiration_date', '2027-01-15')
            ->assertJsonPath('data.status', 'available');

        $this->asToken($tokenA)->getJson('/api/consumables/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/consumables/{$consumableB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $consumableA->delete();

        $this->asToken($tokenA)->getJson("/api/consumables/{$consumableA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_consumable_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('consumables-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'name' => 'Eletrodo Revestido E7018',
            'type' => 'electrode',
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-26A041',
            'certificate_number' => 'CERT-E7018-26A041',
            'expiration_date' => '2027-06-30',
            'status' => 'available',
            'notes' => 'Armazenar em estufa.',
        ];

        $response = $this->asToken($token)->postJson('/api/consumables', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Eletrodo Revestido E7018')
            ->assertJsonPath('data.type', 'electrode')
            ->assertJsonPath('data.aws_classification', 'E7018')
            ->assertJsonPath('data.batch_number', 'LOTE-26A041')
            ->assertJsonPath('data.certificate_number', 'CERT-E7018-26A041')
            ->assertJsonPath('data.expiration_date', '2027-06-30')
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.notes', 'Armazenar em estufa.');

        $consumableId = $response->json('data.id');

        $this->assertDatabaseHas('consumables', [
            'id' => $consumableId,
            'tenant_id' => $tenant->id,
            'name' => 'Eletrodo Revestido E7018',
            'type' => 'electrode',
            'batch_number' => 'LOTE-26A041',
        ]);
        $this->assertDatabaseMissing('consumables', [
            'id' => $consumableId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('consumables', $audit->entity_type);
        $this->assertSame($consumableId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'aws_classification' => 'E7018',
                'batch_number' => 'LOTE-26A041',
                'certificate_number' => 'CERT-E7018-26A041',
                'expiration_date' => '2027-06-30',
                'name' => 'Eletrodo Revestido E7018',
                'notes' => 'Armazenar em estufa.',
                'status' => 'available',
                'type' => 'electrode',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_and_optional_catalog_fields(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/consumables', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));
        $this->assertArrayHasKey('type', $empty->json('error.details'));

        $invalidType = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Consumível',
            'type' => 'invalid',
        ]);
        $invalidType->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('type', $invalidType->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Consumível',
            'type' => 'electrode',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $invalidDateFormat = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Consumível',
            'type' => 'electrode',
            'expiration_date' => '31/12/2027',
        ]);
        $invalidDateFormat->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidDateFormat->json('error.details'));

        $invalidCalendarDate = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Consumível',
            'type' => 'electrode',
            'expiration_date' => '2027-02-30',
        ]);
        $invalidCalendarDate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('expiration_date', $invalidCalendarDate->json('error.details'));

        $tooLong = $this->asToken($token)->postJson('/api/consumables', [
            'name' => str_repeat('a', 151),
            'type' => 'electrode',
            'aws_classification' => str_repeat('b', 81),
        ]);
        $tooLong->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $tooLong->json('error.details'));
        $this->assertArrayHasKey('aws_classification', $tooLong->json('error.details'));

        $this->assertDatabaseCount('consumables', 0);
        $this->assertDatabaseCount('audit_log', 0);

        // Classificação AWS/lote/certificado/validade são opcionais conforme o catálogo.
        $minimal = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Gás de Proteção',
            'type' => 'gas',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.aws_classification', null)
            ->assertJsonPath('data.batch_number', null)
            ->assertJsonPath('data.certificate_number', null)
            ->assertJsonPath('data.expiration_date', null)
            ->assertJsonPath('data.status', 'available');

        // Consumíveis não possuem data de referência no schema; lotes já
        // vencidos podem ser registrados com status expired.
        $expired = $this->asToken($token)->postJson('/api/consumables', [
            'name' => 'Eletrodo Vencido',
            'type' => 'electrode',
            'expiration_date' => '2020-01-01',
            'status' => 'expired',
        ]);
        $expired->assertCreated()
            ->assertJsonPath('data.expiration_date', '2020-01-01')
            ->assertJsonPath('data.status', 'expired');
    }

    public function test_update_changes_fields_audits_the_diff_and_validates_payload(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('consumables-update')->plainTextToken;

        $consumable = $this->createConsumable($tenant, [
            'name' => 'Nome Antigo',
            'type' => ConsumableType::Electrode,
            'aws_classification' => 'E7018',
            'batch_number' => 'LOTE-1',
            'certificate_number' => 'CERT-1',
            'expiration_date' => '2027-01-01',
            'status' => ConsumableStatus::Available,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/consumables/{$consumable->id}", [
            'name' => 'Nome Novo',
            'type' => 'wire',
            'aws_classification' => 'ER70S-6',
            'expiration_date' => '2027-06-01',
            'status' => 'consumed',
            'notes' => 'Novo',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $consumable->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.type', 'wire')
            ->assertJsonPath('data.aws_classification', 'ER70S-6')
            ->assertJsonPath('data.batch_number', 'LOTE-1')
            ->assertJsonPath('data.certificate_number', 'CERT-1')
            ->assertJsonPath('data.expiration_date', '2027-06-01')
            ->assertJsonPath('data.status', 'consumed')
            ->assertJsonPath('data.notes', 'Novo');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('consumables', $audit->entity_type);
        $this->assertSame($consumable->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'aws_classification' => 'E7018',
                'expiration_date' => '2027-01-01',
                'name' => 'Nome Antigo',
                'notes' => null,
                'status' => 'available',
                'type' => 'electrode',
            ],
            'after' => [
                'aws_classification' => 'ER70S-6',
                'expiration_date' => '2027-06-01',
                'name' => 'Nome Novo',
                'notes' => 'Novo',
                'status' => 'consumed',
                'type' => 'wire',
            ],
        ], $audit->diff);

        $invalid = $this->asToken($token)->putJson("/api/consumables/{$consumable->id}", [
            'name' => '',
            'type' => 'invalid',
            'expiration_date' => '2027-02-30',
            'status' => 'invalid',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['name', 'type', 'expiration_date', 'status'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('consumables-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/consumables/{$consumable->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('consumables', [
            'id' => $consumable->id,
            'name' => 'Nome Novo',
            'type' => 'wire',
            'status' => 'consumed',
        ]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('consumables-delete')->plainTextToken;

        $consumable = $this->createConsumable($tenant, [
            'name' => 'Consumível a excluir',
            'type' => ConsumableType::Wire,
            'aws_classification' => 'ER308L',
            'batch_number' => 'LOTE-DEL',
            'certificate_number' => 'CERT-DEL',
            'expiration_date' => '2027-12-31',
            'status' => ConsumableStatus::Consumed,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/consumables/{$consumable->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('consumables', ['id' => $consumable->id]);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('consumables', $audit->entity_type);
        $this->assertSame($consumable->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'aws_classification' => 'ER308L',
                'batch_number' => 'LOTE-DEL',
                'certificate_number' => 'CERT-DEL',
                'expiration_date' => '2027-12-31',
                'name' => 'Consumível a excluir',
                'notes' => 'Observação',
                'status' => 'consumed',
                'type' => 'wire',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/consumables/{$consumable->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/consumables/{$consumable->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/consumables')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $consumable = $this->createConsumable($tenant, ['name' => 'Consumível Base']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('consumables-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/consumables')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/consumables/{$consumable->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $consumable->id);

        $this->asToken($viewerToken)->postJson('/api/consumables', [
            'name' => 'Sem permissão',
            'type' => 'gas',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/consumables/{$consumable->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/consumables/{$consumable->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('consumables-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/consumables', [
                'name' => 'Consumível '.$role->value,
                'type' => 'electrode',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('consumables', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_reads_and_writes(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $consumableA = $this->createConsumable($tenantA, ['name' => 'Consumível A']);
        $consumableB = $this->createConsumable($tenantB, ['name' => 'Consumível B']);

        $this->asToken($tokenA)->getJson('/api/consumables')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $consumableA->id);

        $this->asToken($tokenA)->getJson("/api/consumables/{$consumableB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/consumables/{$consumableB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/consumables/{$consumableB->id}")
            ->assertNotFound();

        $this->asToken($tokenB)->getJson('/api/consumables')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $consumableB->id);

        $this->assertDatabaseHas('consumables', ['id' => $consumableB->id, 'name' => 'Consumível B']);
        $this->assertDatabaseCount('audit_log', 0);
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('consumables-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createConsumable(Tenant $tenant, array $attributes = []): Consumable
    {
        return Consumable::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
