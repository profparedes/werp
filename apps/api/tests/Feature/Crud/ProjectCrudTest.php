<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProjectCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/projects')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/projects', ['code' => 'OS-1', 'name' => 'Projeto'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/projects/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/projects/{$id}", ['name' => 'Projeto'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/projects/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_projects_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $north = Company::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Norte']);
        $south = Company::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Sul']);

        $this->createProject($tenant, [
            'company_id' => $north->id,
            'code' => 'OS-001',
            'name' => 'Caldeiraria Norte',
            'status' => ProjectStatus::InProgress,
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-01',
        ]);
        $this->createProject($tenant, [
            'company_id' => $south->id,
            'code' => 'OS-002',
            'name' => 'Montagem Sul',
            'status' => ProjectStatus::OnHold,
        ]);
        $this->createProject($tenant, [
            'company_id' => $north->id,
            'code' => 'OS-003',
            'name' => 'Caldeiraria Sul',
            'status' => ProjectStatus::InProgress,
        ]);

        $this->asToken($token)->getJson('/api/projects?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'OS-001')
            ->assertJsonPath('data.1.code', 'OS-002')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'code',
                        'name',
                        'status',
                        'company_id',
                        'start_date',
                        'end_date',
                        'description',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/projects?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'OS-003');

        $this->asToken($token)->getJson('/api/projects?search=caldeiraria')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/projects?search=OS-002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-002');

        $this->asToken($token)->getJson('/api/projects?status=in_progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson("/api/projects?company_id={$north->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/projects?search=Sul&status=in_progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-003');

        $this->asToken($token)->getJson('/api/projects?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'OS-002')
            ->assertJsonPath('data.1.code', 'OS-003')
            ->assertJsonPath('data.2.code', 'OS-001');

        $this->asToken($token)->getJson('/api/projects?sort='.urlencode('code; DROP TABLE projects'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'OS-001')
            ->assertJsonPath('data.2.code', 'OS-003');

        $this->asToken($token)->getJson('/api/projects?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $projectA = $this->createProject($tenantA, ['code' => 'OS-A', 'name' => 'Projeto A']);
        $projectB = $this->createProject($tenantB, ['code' => 'OS-B', 'name' => 'Projeto B']);

        $this->asToken($tokenA)->getJson("/api/projects/{$projectA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $projectA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.code', 'OS-A')
            ->assertJsonPath('data.name', 'Projeto A')
            ->assertJsonPath('data.status', $projectA->status->value);

        $this->asToken($tokenA)->getJson('/api/projects/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/projects/{$projectB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $projectA->delete();

        $this->asToken($tokenA)->getJson("/api/projects/{$projectA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_project_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('projects-store')->plainTextToken;
        $company = Company::factory()->create(['tenant_id' => $tenant->id]);

        $payload = [
            'tenant_id' => $otherTenant->id,
            'company_id' => $company->id,
            'code' => 'OS-100',
            'name' => 'Projeto Novo',
            'status' => 'in_progress',
            'start_date' => '2026-01-10',
            'end_date' => '2026-02-20',
            'description' => 'Escopo do projeto',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/projects', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.company_id', $company->id)
            ->assertJsonPath('data.code', 'OS-100')
            ->assertJsonPath('data.name', 'Projeto Novo')
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.start_date', '2026-01-10')
            ->assertJsonPath('data.end_date', '2026-02-20')
            ->assertJsonPath('data.description', 'Escopo do projeto')
            ->assertJsonPath('data.notes', 'Observação');

        $projectId = $response->json('data.id');

        $this->assertDatabaseHas('projects', [
            'id' => $projectId,
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'code' => 'OS-100',
        ]);
        $this->assertDatabaseMissing('projects', [
            'id' => $projectId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('projects', $audit->entity_type);
        $this->assertSame($projectId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'code' => 'OS-100',
                'company_id' => $company->id,
                'description' => 'Escopo do projeto',
                'end_date' => '2026-02-20',
                'name' => 'Projeto Novo',
                'notes' => 'Observação',
                'start_date' => '2026-01-10',
                'status' => 'in_progress',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_payload_references_uniqueness_and_dates(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/projects', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $empty->json('error.details'));
        $this->assertArrayHasKey('name', $empty->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/projects', [
            'code' => 'OS-1',
            'name' => 'Projeto',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $invalidDateFormat = $this->asToken($token)->postJson('/api/projects', [
            'code' => 'OS-1',
            'name' => 'Projeto',
            'start_date' => '01/02/2026',
        ]);
        $invalidDateFormat->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('start_date', $invalidDateFormat->json('error.details'));

        $invalidDates = $this->asToken($token)->postJson('/api/projects', [
            'code' => 'OS-1',
            'name' => 'Projeto',
            'start_date' => '2026-03-01',
            'end_date' => '2026-02-01',
        ]);
        $invalidDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('end_date', $invalidDates->json('error.details'));

        // Empresa de outro tenant / deletada / inexistente é rejeitada.
        $otherCompany = Company::factory()->create(['tenant_id' => $otherTenant->id]);
        $deletedCompany = Company::factory()->create(['tenant_id' => $tenant->id]);
        $deletedCompany->delete();

        foreach ([$otherCompany->id, $deletedCompany->id, (string) Str::uuid()] as $companyId) {
            $response = $this->asToken($token)->postJson('/api/projects', [
                'code' => 'OS-1',
                'name' => 'Projeto',
                'company_id' => $companyId,
            ]);
            $response->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
            $this->assertArrayHasKey('company_id', $response->json('error.details'));
        }

        $this->createProject($tenant, ['code' => 'OS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/projects', [
            'code' => 'OS-DUP',
            'name' => 'Outro projeto',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        // Registro soft-deleted continua ocupando o código (constraint única não parcial).
        $softDeleted = $this->createProject($tenant, ['code' => 'OS-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/projects', [
            'code' => 'OS-SOFT',
            'name' => 'Reutilizando código',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('projects', 2); // OS-DUP + OS-SOFT (soft deleted)
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_conflicts(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('projects-update')->plainTextToken;

        $project = $this->createProject($tenant, [
            'code' => 'OS-OWN',
            'name' => 'Nome Antigo',
            'status' => ProjectStatus::Planned,
        ]);

        $response = $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'code' => 'OS-OWN',
            'name' => 'Nome Novo',
            'status' => 'in_progress',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $project->id)
            ->assertJsonPath('data.code', 'OS-OWN')
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.status', 'in_progress');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('projects', $audit->entity_type);
        $this->assertSame($project->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => ['name' => 'Nome Antigo', 'status' => 'planned'],
            'after' => ['name' => 'Nome Novo', 'status' => 'in_progress'],
        ], $audit->diff);

        $this->createProject($tenant, ['code' => 'OS-1']);
        $otherCompany = Company::factory()->create(['tenant_id' => $otherTenant->id]);

        $duplicate = $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'code' => 'OS-1',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $invalidCompany = $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'company_id' => $otherCompany->id,
        ]);
        $invalidCompany->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('company_id', $invalidCompany->json('error.details'));

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('projects-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/projects/{$project->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'code' => 'OS-OWN',
            'name' => 'Nome Novo',
            'company_id' => null,
        ]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_update_keeps_dates_coherent_with_the_stored_record(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $project = $this->createProject($tenant, [
            'code' => 'OS-DATES',
            'start_date' => '2026-03-01',
            'end_date' => '2026-04-01',
        ]);

        // Apenas end_date, anterior ao início atual.
        $invalidEnd = $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'end_date' => '2026-02-01',
        ]);
        $invalidEnd->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('end_date', $invalidEnd->json('error.details'));

        // Apenas start_date, posterior ao término atual.
        $invalidStart = $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'start_date' => '2026-05-01',
        ]);
        $invalidStart->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('end_date', $invalidStart->json('error.details'));

        // Datas coerentes são aceitas.
        $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'start_date' => '2026-03-15',
            'end_date' => '2026-04-15',
        ])->assertOk()
            ->assertJsonPath('data.start_date', '2026-03-15')
            ->assertJsonPath('data.end_date', '2026-04-15');

        // Limpar a data de início remove a comparação.
        $this->asToken($token)->putJson("/api/projects/{$project->id}", [
            'start_date' => null,
        ])->assertOk()
            ->assertJsonPath('data.start_date', null);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'start_date' => null,
            'end_date' => '2026-04-15',
        ]);
        $this->assertSame(2, AuditLog::withoutGlobalScope('tenant')->where('action', 'update')->count());
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('projects-delete')->plainTextToken;

        $project = $this->createProject($tenant, [
            'company_id' => null,
            'code' => 'OS-DEL',
            'name' => 'Projeto a excluir',
            'status' => ProjectStatus::Completed,
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-01',
            'description' => 'Descrição',
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('projects', ['id' => $project->id]);
        $this->assertDatabaseHas('projects', ['id' => $project->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('projects', $audit->entity_type);
        $this->assertSame($project->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'code' => 'OS-DEL',
                'company_id' => null,
                'description' => 'Descrição',
                'end_date' => '2026-02-01',
                'name' => 'Projeto a excluir',
                'notes' => 'Observação',
                'start_date' => '2026-01-01',
                'status' => 'completed',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/projects/{$project->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/projects/{$project->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $project = $this->createProject($tenant, ['code' => 'OS-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('projects-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $project->id);

        $this->asToken($viewerToken)->postJson('/api/projects', [
            'code' => 'OS-VIEWER',
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/projects/{$project->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/projects/{$project->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('projects-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/projects', [
                'code' => 'OS-'.$role->value,
                'name' => 'Projeto '.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('projects', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_references(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $projectA = $this->createProject($tenantA, ['code' => 'OS-SAME']);
        $projectB = $this->createProject($tenantB, ['code' => 'OS-OTHER']);

        $this->asToken($tokenA)->getJson('/api/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $projectA->id);

        $this->asToken($tokenA)->getJson("/api/projects/{$projectB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/projects/{$projectB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/projects/{$projectB->id}")
            ->assertNotFound();

        // O mesmo código é permitido em outro tenant (unicidade por tenant).
        $this->asToken($tokenB)->postJson('/api/projects', [
            'code' => 'OS-SAME',
            'name' => 'Mesmo código em outro tenant',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/projects', [
            'code' => 'OS-OTHER',
            'name' => 'Mesmo código em outro tenant',
        ])->assertCreated();

        $this->assertDatabaseHas('projects', ['id' => $projectA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('projects', ['id' => $projectB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('projects', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('projects-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProject(Tenant $tenant, array $attributes = []): Project
    {
        return Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => null,
            ...$attributes,
        ]);
    }
}
