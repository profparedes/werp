<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\UserRole;
use App\Enums\WelderStatus;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Welder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class WelderCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_welders_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/welders')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/welders', ['name' => 'Soldador', 'sinete' => 'SIN-1'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/welders/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/welders/{$id}", ['name' => 'Soldador'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/welders/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_welders_with_search_filter_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        Welder::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Ana Souza',
            'sinete' => 'SIN-001',
            'registration_code' => 'MAT-001',
            'status' => WelderStatus::Suspended,
        ]);
        Welder::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Bruno Lima',
            'sinete' => 'SIN-002',
            'registration_code' => 'MAT-002',
            'status' => WelderStatus::Inactive,
        ]);
        Welder::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Carlos Rocha',
            'sinete' => 'SIN-003',
            'registration_code' => 'MAT-003',
            'status' => WelderStatus::Active,
        ]);

        $this->asToken($token)->getJson('/api/welders?page=1&pageSize=2')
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
                        'sinete',
                        'registration_code',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/welders?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/welders?search=ana')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.sinete', 'SIN-001');

        $this->asToken($token)->getJson('/api/welders?search=SIN-00')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/welders?status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Carlos Rocha');

        $this->asToken($token)->getJson('/api/welders?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Carlos Rocha')
            ->assertJsonPath('data.2.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/welders?sort='.urlencode('name; DROP TABLE welders'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Ana Souza');

        $this->asToken($token)->getJson('/api/welders?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $welderA = Welder::factory()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Soldador A',
            'sinete' => 'SIN-A',
            'status' => WelderStatus::Active,
        ]);
        $welderB = Welder::factory()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Soldador B',
            'sinete' => 'SIN-B',
        ]);

        $this->asToken($tokenA)->getJson("/api/welders/{$welderA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $welderA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.name', 'Soldador A')
            ->assertJsonPath('data.sinete', 'SIN-A')
            ->assertJsonPath('data.status', 'active');

        $this->asToken($tokenA)->getJson('/api/welders/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/welders/{$welderB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $welderA->delete();

        $this->asToken($tokenA)->getJson("/api/welders/{$welderA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_welder_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('welders-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'name' => 'Carlos Rocha',
            'sinete' => 'SIN-100',
            'registration_code' => 'MAT-100',
            'status' => 'active',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/welders', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Carlos Rocha')
            ->assertJsonPath('data.sinete', 'SIN-100')
            ->assertJsonPath('data.registration_code', 'MAT-100')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.notes', 'Observação');

        $welderId = $response->json('data.id');

        $this->assertDatabaseHas('welders', [
            'id' => $welderId,
            'tenant_id' => $tenant->id,
            'sinete' => 'SIN-100',
        ]);
        $this->assertDatabaseMissing('welders', [
            'id' => $welderId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('welders', $audit->entity_type);
        $this->assertSame($welderId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'name' => 'Carlos Rocha',
                'notes' => 'Observação',
                'registration_code' => 'MAT-100',
                'sinete' => 'SIN-100',
                'status' => 'active',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enum_and_sinete_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/welders', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));
        $this->assertArrayHasKey('sinete', $empty->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/welders', [
            'name' => 'Soldador',
            'sinete' => 'SIN-1',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $this->createWelder($tenant, ['sinete' => 'SIN-DUP']);

        // Unicidade de sinete por tenant retorna 422 VALIDATION_ERROR (padrão WERP-019).
        $duplicate = $this->asToken($token)->postJson('/api/welders', [
            'name' => 'Outro soldador',
            'sinete' => 'SIN-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('sinete', $duplicate->json('error.details'));

        // Registro soft-deleted continua ocupando o sinete (constraint única não parcial).
        $softDeleted = $this->createWelder($tenant, ['sinete' => 'SIN-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/welders', [
            'name' => 'Reutilizando sinete',
            'sinete' => 'SIN-SOFT',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('sinete', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('welders', 2); // SIN-DUP + SIN-SOFT (soft deleted)
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_sinete(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('welders-update')->plainTextToken;

        $welder = $this->createWelder($tenant, [
            'name' => 'Nome Antigo',
            'sinete' => 'SIN-OWN',
            'status' => WelderStatus::Active,
        ]);

        $response = $this->asToken($token)->putJson("/api/welders/{$welder->id}", [
            'name' => 'Nome Novo',
            'sinete' => 'SIN-OWN',
            'status' => 'suspended',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $welder->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.sinete', 'SIN-OWN')
            ->assertJsonPath('data.status', 'suspended');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('welders', $audit->entity_type);
        $this->assertSame($welder->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => ['name' => 'Nome Antigo', 'status' => 'active'],
            'after' => ['name' => 'Nome Novo', 'status' => 'suspended'],
        ], $audit->diff);

        $this->createWelder($tenant, ['sinete' => 'SIN-DUP']);

        $duplicate = $this->asToken($token)->putJson("/api/welders/{$welder->id}", [
            'sinete' => 'SIN-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('sinete', $duplicate->json('error.details'));

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('welders-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/welders/{$welder->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('welders', [
            'id' => $welder->id,
            'sinete' => 'SIN-OWN',
            'name' => 'Nome Novo',
        ]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('welders-delete')->plainTextToken;

        $welder = $this->createWelder($tenant, [
            'name' => 'Soldador a excluir',
            'sinete' => 'SIN-DEL',
            'registration_code' => 'MAT-DEL',
            'status' => WelderStatus::Inactive,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/welders/{$welder->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('welders', ['id' => $welder->id]);
        $this->assertDatabaseHas('welders', ['id' => $welder->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('welders', $audit->entity_type);
        $this->assertSame($welder->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'name' => 'Soldador a excluir',
                'notes' => 'Observação',
                'registration_code' => 'MAT-DEL',
                'sinete' => 'SIN-DEL',
                'status' => 'inactive',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/welders/{$welder->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/welders/{$welder->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/welders')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $welder = $this->createWelder($tenant, ['sinete' => 'SIN-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('welders-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/welders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/welders/{$welder->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $welder->id);

        $this->asToken($viewerToken)->postJson('/api/welders', [
            'name' => 'Sem permissão',
            'sinete' => 'SIN-VIEWER',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/welders/{$welder->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/welders/{$welder->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('welders-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/welders', [
                'name' => 'Soldador '.$role->value,
                'sinete' => 'SIN-'.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('welders', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_sinete_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $welderA = $this->createWelder($tenantA, ['sinete' => 'SIN-SAME']);
        $welderB = $this->createWelder($tenantB, ['sinete' => 'SIN-OTHER']);

        $this->asToken($tokenA)->getJson('/api/welders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $welderA->id);

        $this->asToken($tokenA)->getJson("/api/welders/{$welderB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/welders/{$welderB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/welders/{$welderB->id}")
            ->assertNotFound();

        // O mesmo sinete é permitido em outro tenant (unicidade por tenant).
        $this->asToken($tokenB)->postJson('/api/welders', [
            'name' => 'Mesmo sinete em outro tenant',
            'sinete' => 'SIN-SAME',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/welders', [
            'name' => 'Mesmo sinete em outro tenant',
            'sinete' => 'SIN-OTHER',
        ])->assertCreated();

        $this->assertDatabaseHas('welders', ['id' => $welderA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('welders', ['id' => $welderB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('welders', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('welders-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createWelder(Tenant $tenant, array $attributes = []): Welder
    {
        return Welder::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
