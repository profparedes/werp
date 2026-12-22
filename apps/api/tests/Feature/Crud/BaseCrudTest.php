<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Exceptions\ConflictException;
use App\Http\Controllers\Api\BaseCrudController;
use App\Http\Middleware\EstablishTenantContext;
use App\Http\Middleware\ResolveTenant;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Crud\TestAdminOnlyProjectPolicy;
use Tests\Support\Crud\TestConflictProjectController;
use Tests\Support\Crud\TestProjectController;
use Tests\Support\Crud\TestProjectPolicy;
use Tests\TestCase;

class BaseCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Gate::policy(Project::class, TestProjectPolicy::class);

        Route::middleware([EstablishTenantContext::class, 'auth:sanctum', ResolveTenant::class])
            ->prefix('api/_test')
            ->group(function (): void {
                Route::apiResource('projects', TestProjectController::class)
                    ->parameters(['projects' => 'id']);
                Route::post('conflict-projects', [TestConflictProjectController::class, 'store']);
            });
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_crud_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/_test/projects')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/_test/projects', ['code' => 'OS-1', 'name' => 'Teste'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/_test/projects/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/_test/projects/{$id}", ['name' => 'Teste'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/_test/projects/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_data_with_the_standard_envelope(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        foreach (['OS-003', 'OS-001', 'OS-002'] as $code) {
            $this->createProject($tenant, ['code' => $code, 'name' => "Projeto {$code}"]);
        }

        $response = $this->asToken($token)->getJson('/api/_test/projects?page=1&pageSize=2');

        $response->assertOk()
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
                        'company_id',
                        'code',
                        'name',
                        'status',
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

        $this->asToken($token)->getJson('/api/_test/projects?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'OS-003');

        $this->asToken($token)->getJson('/api/_test/projects')
            ->assertOk()
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', BaseCrudController::DEFAULT_PAGE_SIZE)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_index_clamps_page_size_and_falls_back_on_invalid_pagination_params(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $this->createProject($tenant);

        $this->asToken($token)->getJson('/api/_test/projects?pageSize=1000')
            ->assertOk()
            ->assertJsonPath('meta.pageSize', 100);

        $this->asToken($token)->getJson('/api/_test/projects?pageSize=0&page=abc')
            ->assertOk()
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', BaseCrudController::DEFAULT_PAGE_SIZE);

        $this->asToken($token)->getJson('/api/_test/projects?pageSize[]=10')
            ->assertOk()
            ->assertJsonPath('meta.pageSize', BaseCrudController::DEFAULT_PAGE_SIZE);
    }

    public function test_index_supports_search_filters_and_safe_sorting(): void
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

        // Busca textual case-insensitive em múltiplas colunas.
        $this->asToken($token)->getJson('/api/_test/projects?search=caldeiraria')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.code', 'OS-001')
            ->assertJsonPath('data.1.code', 'OS-003');

        $this->asToken($token)->getJson('/api/_test/projects?search=OS-002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-002');

        // Filtros exatos configurados.
        $this->asToken($token)->getJson('/api/_test/projects?status=on_hold')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-002');

        $this->asToken($token)->getJson("/api/_test/projects?company_id={$north->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Busca + filtro combinados.
        $this->asToken($token)->getJson('/api/_test/projects?search=Sul&status=in_progress')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-003');

        // Filtro desconhecido é ignorado.
        $this->asToken($token)->getJson('/api/_test/projects?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        // Ordenação permitida (desc).
        $this->asToken($token)->getJson('/api/_test/projects?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'OS-002')
            ->assertJsonPath('data.1.code', 'OS-003')
            ->assertJsonPath('data.2.code', 'OS-001');

        // Sort fora da allowlist cai no default (code asc), sem erro/SQL injection.
        $this->asToken($token)->getJson('/api/_test/projects?sort='.urlencode('code; DROP TABLE projects'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'OS-001')
            ->assertJsonPath('data.2.code', 'OS-003');

        // Direction inválida cai na direção default (asc).
        $this->asToken($token)->getJson('/api/_test/projects?sort=name&direction=sideways')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'OS-001')
            ->assertJsonPath('data.1.code', 'OS-003')
            ->assertJsonPath('data.2.code', 'OS-002');
    }

    public function test_index_supports_batch_ids_filter_with_tenant_and_soft_delete_isolation(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $projectA1 = $this->createProject($tenantA, ['code' => 'OS-A1', 'name' => 'Projeto A1']);
        $projectA2 = $this->createProject($tenantA, ['code' => 'OS-A2', 'name' => 'Projeto A2']);
        $projectA3 = $this->createProject($tenantA, ['code' => 'OS-A3', 'name' => 'Projeto A3']);
        $projectB = $this->createProject($tenantB, ['code' => 'OS-B1', 'name' => 'Projeto B1']);

        $projectA3->delete();

        // Lista separada por vírgula, com outro tenant, soft-deleted e ID inválido.
        $this->asToken($tokenA)
            ->getJson('/api/_test/projects?ids='.implode(',', [
                $projectA1->id,
                $projectA2->id,
                $projectA3->id,
                $projectB->id,
                'not-a-uuid',
            ]))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'OS-A1')
            ->assertJsonPath('data.1.code', 'OS-A2');

        // Formato array (`ids[]=...`) também é aceito.
        $this->asToken($tokenA)
            ->getJson('/api/_test/projects?ids[]='.$projectA1->id.'&ids[]='.$projectA2->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.code', 'OS-A1')
            ->assertJsonPath('data.1.code', 'OS-A2');

        // IDs inválidos/vazios não quebram a consulta.
        $this->asToken($tokenA)
            ->getJson('/api/_test/projects?ids=not-a-uuid')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');

        $this->asToken($tokenA)
            ->getJson('/api/_test/projects?ids=')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Combina com os demais filtros da listagem.
        $this->asToken($tokenA)
            ->getJson('/api/_test/projects?ids='.$projectA1->id.','.$projectA2->id.'&search=A2')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'OS-A2');
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $projectA = $this->createProject($tenantA, ['code' => 'OS-A', 'name' => 'Projeto A']);
        $projectB = $this->createProject($tenantB, ['code' => 'OS-B', 'name' => 'Projeto B']);

        $this->asToken($tokenA)->getJson("/api/_test/projects/{$projectA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $projectA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.code', 'OS-A')
            ->assertJsonPath('data.name', 'Projeto A')
            ->assertJsonPath('data.status', $projectA->status->value);

        $this->asToken($tokenA)->getJson('/api/_test/projects/'.Str::uuid())
            ->assertNotFound()
            ->assertJson([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Recurso não encontrado.',
                ],
            ]);

        $this->asToken($tokenA)->getJson("/api/_test/projects/{$projectB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $projectA->delete();

        $this->asToken($tokenA)->getJson("/api/_test/projects/{$projectA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_record_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('crud-store')->plainTextToken;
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

        $response = $this->asToken($token)->postJson('/api/_test/projects', $payload);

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

        $empty = $this->asToken($token)->postJson('/api/_test/projects', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $empty->json('error.details'));
        $this->assertArrayHasKey('name', $empty->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/_test/projects', [
            'code' => 'OS-1',
            'name' => 'Projeto',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $invalidDates = $this->asToken($token)->postJson('/api/_test/projects', [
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
            $response = $this->asToken($token)->postJson('/api/_test/projects', [
                'code' => 'OS-1',
                'name' => 'Projeto',
                'company_id' => $companyId,
            ]);
            $response->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
            $this->assertArrayHasKey('company_id', $response->json('error.details'));
        }

        $this->createProject($tenant, ['code' => 'OS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/_test/projects', [
            'code' => 'OS-DUP',
            'name' => 'Outro projeto',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        // Registro soft-deleted continua ocupando o código (constraint única não parcial).
        $softDeleted = $this->createProject($tenant, ['code' => 'OS-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/_test/projects', [
            'code' => 'OS-SOFT',
            'name' => 'Reutilizando código',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('projects', 2); // OS-DUP + OS-SOFT (soft deleted)
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_changes_fields_audits_only_the_changed_diff_and_keeps_own_code(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('crud-update')->plainTextToken;

        $project = $this->createProject($tenant, [
            'code' => 'OS-OWN',
            'name' => 'Nome Antigo',
            'status' => ProjectStatus::Planned,
        ]);

        $response = $this->asToken($token)->putJson("/api/_test/projects/{$project->id}", [
            'code' => 'OS-OWN',
            'name' => 'Nome Novo',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $project->id)
            ->assertJsonPath('data.code', 'OS-OWN')
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.status', 'planned');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'code' => 'OS-OWN',
            'name' => 'Nome Novo',
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('projects', $audit->entity_type);
        $this->assertSame($project->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => ['name' => 'Nome Antigo'],
            'after' => ['name' => 'Nome Novo'],
        ], $audit->diff);
    }

    public function test_update_rejects_duplicate_code_and_cross_tenant_references(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createProject($tenant, ['code' => 'OS-1']);
        $project = $this->createProject($tenant, ['code' => 'OS-2']);
        $otherCompany = Company::factory()->create(['tenant_id' => $otherTenant->id]);

        $duplicate = $this->asToken($token)->putJson("/api/_test/projects/{$project->id}", [
            'code' => 'OS-1',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('code', $duplicate->json('error.details'));

        $invalidCompany = $this->asToken($token)->putJson("/api/_test/projects/{$project->id}", [
            'company_id' => $otherCompany->id,
        ]);
        $invalidCompany->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('company_id', $invalidCompany->json('error.details'));

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('crud-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/_test/projects/{$project->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'code' => 'OS-2',
            'company_id' => null,
        ]);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('crud-delete')->plainTextToken;

        $project = $this->createProject($tenant, [
            'code' => 'OS-DEL',
            'name' => 'Projeto a excluir',
            'status' => ProjectStatus::Completed,
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-01',
            'description' => 'Descrição',
            'notes' => 'Observação',
        ]);

        $response = $this->asToken($token)->deleteJson("/api/_test/projects/{$project->id}");

        $response->assertOk()->assertJsonPath('data', null);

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

        $this->asToken($token)->getJson("/api/_test/projects/{$project->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/_test/projects/{$project->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/_test/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $project = $this->createProject($tenant, ['code' => 'OS-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('crud-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/_test/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/_test/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $project->id);

        $this->asToken($viewerToken)->postJson('/api/_test/projects', [
            'code' => 'OS-VIEWER',
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/_test/projects/{$project->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/_test/projects/{$project->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('audit_log', 0);

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('crud-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/_test/projects', [
                'code' => 'OS-'.$role->value,
                'name' => 'Projeto '.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.code', 'OS-'.$role->value)
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('projects', 4);
        $this->assertDatabaseCount('audit_log', 3);
        $this->assertSame(3, AuditLog::withoutGlobalScope('tenant')->where('action', 'create')->count());
    }

    public function test_policy_writable_roles_can_be_overridden_by_the_module(): void
    {
        $tenant = Tenant::factory()->create();
        Gate::policy(Project::class, TestAdminOnlyProjectPolicy::class);

        $engineer = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $engineerToken = $engineer->createToken('crud-override-engineer')->plainTextToken;

        $this->asToken($engineerToken)->postJson('/api/_test/projects', [
            'code' => 'OS-ENG',
            'name' => 'Projeto engenheiro',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $adminToken = $admin->createToken('crud-override-admin')->plainTextToken;

        $this->asToken($adminToken)->postJson('/api/_test/projects', [
            'code' => 'OS-ADM',
            'name' => 'Projeto admin',
        ])->assertCreated()->assertJsonPath('data.code', 'OS-ADM');

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_references(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $userA = User::factory()->for($tenantA)->create(['role' => UserRole::Admin]);
        $userB = User::factory()->for($tenantB)->create(['role' => UserRole::Admin]);
        $tokenA = $userA->createToken('crud-iso-a')->plainTextToken;
        $tokenB = $userB->createToken('crud-iso-b')->plainTextToken;

        $projectA = $this->createProject($tenantA, ['code' => 'OS-SAME']);
        $projectB = $this->createProject($tenantB, ['code' => 'OS-OTHER']);

        $this->asToken($tokenA)->getJson('/api/_test/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $projectA->id);

        $this->asToken($tokenA)->getJson("/api/_test/projects/{$projectB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/_test/projects/{$projectB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/_test/projects/{$projectB->id}")
            ->assertNotFound();

        // O mesmo código é permitido em outro tenant (unicidade por tenant).
        $this->asToken($tokenB)->postJson('/api/_test/projects', [
            'code' => 'OS-SAME',
            'name' => 'Mesmo código em outro tenant',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/_test/projects', [
            'code' => 'OS-OTHER',
            'name' => 'Mesmo código em outro tenant',
        ])->assertCreated();

        $this->assertDatabaseHas('projects', ['id' => $projectA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('projects', ['id' => $projectB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('projects', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
        $this->assertDatabaseHas('projects', ['id' => $projectB->id, 'name' => $projectB->name]);
    }

    public function test_database_integrity_conflicts_are_rendered_as_409_envelope(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createProject($tenant, ['code' => 'OS-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/_test/conflict-projects', [
            'code' => 'OS-DUP',
            'name' => 'Duplicado sem regra no request',
        ]);

        $duplicate->assertStatus(409)
            ->assertJson([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Já existe um registro com os valores informados.',
                ],
            ]);

        $foreignKey = $this->asToken($token)->postJson('/api/_test/conflict-projects', [
            'code' => 'OS-FK',
            'name' => 'Empresa inexistente',
            'company_id' => (string) Str::uuid(),
        ]);

        $foreignKey->assertStatus(409)
            ->assertJson([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Operação viola uma restrição de integridade dos dados.',
                ],
            ]);

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('audit_log', 0);

        Route::get('/api/_test/conflicts/dependent', function (): never {
            throw new ConflictException('Registro possui dependentes ativos.', [
                'dependents' => ['joints' => 2],
            ]);
        });

        $this->asToken($token)->getJson('/api/_test/conflicts/dependent')
            ->assertStatus(409)
            ->assertJson([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Registro possui dependentes ativos.',
                    'details' => ['dependents' => ['joints' => 2]],
                ],
            ]);
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('crud-test')->plainTextToken;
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
