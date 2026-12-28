<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\OperationalStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Operational;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationalCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/operational')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/operational', ['name' => 'Operador', 'function' => 'Montador'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/operational/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/operational/{$id}", ['name' => 'Operador'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/operational/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_legacy_welders_route_is_removed(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->asToken($token)->getJson('/api/welders')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_index_returns_paginated_operational_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        Operational::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Ana Souza',
            'function' => 'Montadora',
            'registration_code' => 'MAT-001',
            'status' => OperationalStatus::Suspended,
        ]);
        Operational::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Bruno Lima',
            'function' => 'Caldeireiro',
            'registration_code' => 'MAT-002',
            'status' => OperationalStatus::Inactive,
        ]);
        Operational::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Carlos Rocha',
            'function' => 'Esmerilhador',
            'registration_code' => 'MAT-003',
            'status' => OperationalStatus::Active,
        ]);

        $this->asToken($token)->getJson('/api/operational?page=1&pageSize=2')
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
                        'function',
                        'registration_code',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/operational?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/operational?search=ana')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.registration_code', 'MAT-001');

        $this->asToken($token)->getJson('/api/operational?search=Esmerilhador')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/operational?search=MAT-00')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/operational?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/operational?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Carlos Rocha')
            ->assertJsonPath('data.2.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/operational?sort='.urlencode('name; DROP TABLE operational'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/operational?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $operationalA = Operational::factory()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Operador A',
            'function' => 'Montador',
            'status' => OperationalStatus::Active,
        ]);
        $operationalB = Operational::factory()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Operador B',
            'function' => 'Caldeireiro',
        ]);

        $this->asToken($tokenA)->getJson("/api/operational/{$operationalA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $operationalA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.name', 'Operador A')
            ->assertJsonPath('data.function', 'Montador')
            ->assertJsonPath('data.status', 'active');

        $this->asToken($tokenA)->getJson('/api/operational/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/operational/{$operationalB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $operationalA->delete();

        $this->asToken($tokenA)->getJson("/api/operational/{$operationalA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_operational_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('operational-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'name' => 'Carlos Rocha',
            'function' => 'Esmerilhador',
            'registration_code' => 'MAT-100',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/operational', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Carlos Rocha')
            ->assertJsonPath('data.function', 'Esmerilhador')
            ->assertJsonPath('data.registration_code', 'MAT-100')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $operationalId = $response->json('data.id');

        $this->assertDatabaseHas('operational', [
            'id' => $operationalId,
            'tenant_id' => $tenant->id,
            'function' => 'Esmerilhador',
        ]);
        $this->assertDatabaseMissing('operational', [
            'id' => $operationalId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('operational', $audit->entity_type);
        $this->assertSame($operationalId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'function' => 'Esmerilhador',
                'name' => 'Carlos Rocha',
                'notes' => 'Observação',
                'registration_code' => 'MAT-100',
                'status' => 'active',
            ],
        ], $audit->diff);

        $defaultStatus = $this->asToken($token)->postJson('/api/operational', [
            'name' => 'Sem status',
            'function' => 'Ajudante de Produção',
        ]);

        $defaultStatus->assertCreated()
            ->assertJsonPath('data.registration_code', null)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', null);
    }

    public function test_store_validates_required_fields_lengths_and_status_enum(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/operational', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));
        $this->assertArrayHasKey('function', $empty->json('error.details'));
        $this->assertArrayNotHasKey('registration_code', $empty->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/operational', [
            'name' => 'Operador',
            'function' => 'Montador',
            'status' => 'terminated',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $tooLong = $this->asToken($token)->postJson('/api/operational', [
            'name' => str_repeat('a', 151),
            'function' => str_repeat('b', 101),
            'registration_code' => str_repeat('c', 51),
        ]);
        $tooLong->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['name', 'function', 'registration_code'] as $field) {
            $this->assertArrayHasKey($field, $tooLong->json('error.details'));
        }

        $invalidTypes = $this->asToken($token)->postJson('/api/operational', [
            'name' => ['not', 'a', 'string'],
            'function' => ['not', 'a', 'string'],
            'registration_code' => ['not', 'a', 'string'],
            'notes' => ['not', 'a', 'string'],
        ]);
        $invalidTypes->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['name', 'function', 'registration_code', 'notes'] as $field) {
            $this->assertArrayHasKey($field, $invalidTypes->json('error.details'));
        }

        $this->assertDatabaseCount('operational', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_changes_fields_audits_the_diff_and_validates_payload(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('operational-update')->plainTextToken;

        $operational = $this->createOperational($tenant, [
            'name' => 'Nome Antigo',
            'function' => 'Montador',
            'registration_code' => null,
            'status' => OperationalStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/operational/{$operational->id}", [
            'name' => 'Nome Novo',
            'function' => 'Caldeireiro',
            'registration_code' => 'MAT-200',
            'status' => 'suspended',
            'notes' => 'Atualizado',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $operational->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.function', 'Caldeireiro')
            ->assertJsonPath('data.registration_code', 'MAT-200')
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.notes', 'Atualizado');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('operational', $audit->entity_type);
        $this->assertSame($operational->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'function' => 'Montador',
                'name' => 'Nome Antigo',
                'notes' => null,
                'registration_code' => null,
                'status' => 'active',
            ],
            'after' => [
                'function' => 'Caldeireiro',
                'name' => 'Nome Novo',
                'notes' => 'Atualizado',
                'registration_code' => 'MAT-200',
                'status' => 'suspended',
            ],
        ], $audit->diff);

        $this->asToken($token)->putJson("/api/operational/{$operational->id}", [
            'registration_code' => null,
            'notes' => null,
        ])->assertOk()
            ->assertJsonPath('data.registration_code', null)
            ->assertJsonPath('data.notes', null);

        $this->asToken($token)->putJson("/api/operational/{$operational->id}", [
            'status' => 'invalid',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->asToken($token)->putJson("/api/operational/{$operational->id}", [
            'name' => '',
            'function' => '',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('operational-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/operational/{$operational->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('operational', [
            'id' => $operational->id,
            'function' => 'Caldeireiro',
            'name' => 'Nome Novo',
            'status' => 'suspended',
        ]);
        $this->assertDatabaseCount('audit_log', 2);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('operational-delete')->plainTextToken;

        $operational = $this->createOperational($tenant, [
            'name' => 'Operador a excluir',
            'function' => 'Operador de Máquina',
            'registration_code' => 'MAT-DEL',
            'status' => OperationalStatus::Inactive,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/operational/{$operational->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('operational', ['id' => $operational->id]);
        $this->assertDatabaseHas('operational', ['id' => $operational->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('operational', $audit->entity_type);
        $this->assertSame($operational->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'function' => 'Operador de Máquina',
                'name' => 'Operador a excluir',
                'notes' => 'Observação',
                'registration_code' => 'MAT-DEL',
                'status' => 'inactive',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/operational/{$operational->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/operational/{$operational->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/operational')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $operational = $this->createOperational($tenant, [
            'name' => 'Operador Base',
            'function' => 'Ajudante de Produção',
        ]);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('operational-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/operational')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/operational/{$operational->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $operational->id);

        $this->asToken($viewerToken)->postJson('/api/operational', [
            'name' => 'Sem permissão',
            'function' => 'Montador',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/operational/{$operational->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/operational/{$operational->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('operational-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/operational', [
                'name' => 'Operador '.$role->value,
                'function' => 'Montador',
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('operational', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_metadata(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $operationalA = $this->createOperational($tenantA, [
            'name' => 'Operador A',
            'function' => 'Montador',
            'registration_code' => 'MAT-SAME',
        ]);
        $operationalB = $this->createOperational($tenantB, [
            'name' => 'Operador B',
            'function' => 'Caldeireiro',
            'registration_code' => 'MAT-OTHER',
        ]);

        $this->asToken($tokenA)->getJson('/api/operational')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $operationalA->id);

        $this->asToken($tokenA)->getJson("/api/operational/{$operationalB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/operational/{$operationalB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/operational/{$operationalB->id}")
            ->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/operational', [
            'name' => 'Mesma matrícula em outro tenant',
            'function' => 'Esmerilhador',
            'registration_code' => 'MAT-SAME',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/operational', [
            'name' => 'Mesma matrícula em outro tenant',
            'function' => 'Esmerilhador',
            'registration_code' => 'MAT-OTHER',
        ])->assertCreated();

        $this->assertDatabaseHas('operational', ['id' => $operationalA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('operational', ['id' => $operationalB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('operational', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('operational-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createOperational(Tenant $tenant, array $attributes = []): Operational
    {
        return Operational::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
