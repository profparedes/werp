<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\CompanyType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_companies_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/companies')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/companies', ['name' => 'Empresa'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/companies/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/companies/{$id}", ['name' => 'Empresa'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/companies/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_companies_with_search_filter_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        Company::factory()->create([
            'tenant_id' => $tenant->id,
            'type' => CompanyType::Customer,
            'name' => 'Alpha Cliente',
            'document' => '11.111.111/0001-11',
        ]);
        Company::factory()->create([
            'tenant_id' => $tenant->id,
            'type' => CompanyType::Supplier,
            'name' => 'Beta Fornecedor',
            'document' => '22.222.222/0001-22',
        ]);
        Company::factory()->create([
            'tenant_id' => $tenant->id,
            'type' => CompanyType::Partner,
            'name' => 'Gama Parceiro',
            'document' => 'ALFA-003',
        ]);

        $this->asToken($token)->getJson('/api/companies?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Alpha Cliente')
            ->assertJsonPath('data.1.name', 'Beta Fornecedor')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'type',
                        'name',
                        'document',
                        'contact_name',
                        'email',
                        'phone',
                        'address',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/companies?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Gama Parceiro');

        // Busca textual por nome e documento.
        $this->asToken($token)->getJson('/api/companies?search=cliente')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Alpha Cliente');

        $this->asToken($token)->getJson('/api/companies?search=alfa')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.document', 'ALFA-003');

        // Filtro exato por tipo.
        $this->asToken($token)->getJson('/api/companies?type=supplier')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Beta Fornecedor');

        // Ordenação permitida e fallback seguro.
        $this->asToken($token)->getJson('/api/companies?sort=name&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Gama Parceiro')
            ->assertJsonPath('data.2.name', 'Alpha Cliente');

        $this->asToken($token)->getJson('/api/companies?sort='.urlencode('name; DROP TABLE companies'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Alpha Cliente');

        $this->asToken($token)->getJson('/api/companies?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $companyA = Company::factory()->create([
            'tenant_id' => $tenantA->id,
            'type' => CompanyType::Supplier,
            'name' => 'Empresa A',
        ]);
        $companyB = Company::factory()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Empresa B',
        ]);

        $this->asToken($tokenA)->getJson("/api/companies/{$companyA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $companyA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.type', 'supplier')
            ->assertJsonPath('data.name', 'Empresa A');

        $this->asToken($tokenA)->getJson('/api/companies/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/companies/{$companyB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $companyA->delete();

        $this->asToken($tokenA)->getJson("/api/companies/{$companyA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_a_company_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('companies-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'type' => 'supplier',
            'name' => 'Fornecedor Norte',
            'document' => '12.345.678/0001-90',
            'contact_name' => 'Ana Souza',
            'email' => 'ana@example.com',
            'phone' => '+55 11 99999-0000',
            'address' => 'Rua A, 10',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/companies', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.type', 'supplier')
            ->assertJsonPath('data.name', 'Fornecedor Norte')
            ->assertJsonPath('data.document', '12.345.678/0001-90')
            ->assertJsonPath('data.contact_name', 'Ana Souza')
            ->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonPath('data.phone', '+55 11 99999-0000')
            ->assertJsonPath('data.address', 'Rua A, 10')
            ->assertJsonPath('data.notes', 'Observação');

        $companyId = $response->json('data.id');

        $this->assertDatabaseHas('companies', [
            'id' => $companyId,
            'tenant_id' => $tenant->id,
            'type' => 'supplier',
            'name' => 'Fornecedor Norte',
        ]);
        $this->assertDatabaseMissing('companies', [
            'id' => $companyId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('companies', $audit->entity_type);
        $this->assertSame($companyId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'address' => 'Rua A, 10',
                'contact_name' => 'Ana Souza',
                'document' => '12.345.678/0001-90',
                'email' => 'ana@example.com',
                'name' => 'Fornecedor Norte',
                'notes' => 'Observação',
                'phone' => '+55 11 99999-0000',
                'type' => 'supplier',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enum_document_and_email(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/companies', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));

        $invalidType = $this->asToken($token)->postJson('/api/companies', [
            'name' => 'Empresa',
            'type' => 'invalid',
        ]);
        $invalidType->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('type', $invalidType->json('error.details'));

        $invalidDocument = $this->asToken($token)->postJson('/api/companies', [
            'name' => 'Empresa',
            'document' => '12.34!56/0001-90',
        ]);
        $invalidDocument->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('document', $invalidDocument->json('error.details'));

        $invalidEmail = $this->asToken($token)->postJson('/api/companies', [
            'name' => 'Empresa',
            'email' => 'nao-e-um-email',
        ]);
        $invalidEmail->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('email', $invalidEmail->json('error.details'));

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_changes_fields_and_audits_only_the_changed_diff(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('companies-update')->plainTextToken;

        $company = Company::factory()->create([
            'tenant_id' => $tenant->id,
            'type' => CompanyType::Customer,
            'name' => 'Nome Antigo',
        ]);

        $response = $this->asToken($token)->putJson("/api/companies/{$company->id}", [
            'name' => 'Nome Novo',
            'type' => 'partner',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $company->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.type', 'partner');

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Nome Novo',
            'type' => 'partner',
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('companies', $audit->entity_type);
        $this->assertSame($company->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => ['name' => 'Nome Antigo', 'type' => 'customer'],
            'after' => ['name' => 'Nome Novo', 'type' => 'partner'],
        ], $audit->diff);
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('companies-delete')->plainTextToken;

        $company = Company::factory()->create([
            'tenant_id' => $tenant->id,
            'type' => CompanyType::Customer,
            'name' => 'Empresa a excluir',
            'document' => '12.345.678/0001-90',
            'contact_name' => null,
            'email' => null,
            'phone' => null,
            'address' => null,
            'notes' => null,
        ]);

        $this->asToken($token)->deleteJson("/api/companies/{$company->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
        $this->assertDatabaseHas('companies', ['id' => $company->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('companies', $audit->entity_type);
        $this->assertSame($company->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'address' => null,
                'contact_name' => null,
                'document' => '12.345.678/0001-90',
                'email' => null,
                'name' => 'Empresa a excluir',
                'notes' => null,
                'phone' => null,
                'type' => 'customer',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/companies/{$company->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $company = Company::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Empresa Base',
        ]);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('companies-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/companies/{$company->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $company->id);

        $this->asToken($viewerToken)->postJson('/api/companies', ['name' => 'Sem permissão'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
        $this->asToken($viewerToken)->putJson("/api/companies/{$company->id}", ['name' => 'Sem permissão'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
        $this->asToken($viewerToken)->deleteJson("/api/companies/{$company->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('companies-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/companies', [
                'name' => 'Empresa '.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('companies', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_reads_and_writes(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $companyA = Company::factory()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Empresa A',
        ]);
        $companyB = Company::factory()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Empresa B',
        ]);

        $this->asToken($tokenA)->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $companyA->id);

        $this->asToken($tokenA)->getJson("/api/companies/{$companyB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/companies/{$companyB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/companies/{$companyB->id}")
            ->assertNotFound();

        $this->asToken($tokenB)->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $companyB->id);

        $this->assertDatabaseHas('companies', [
            'id' => $companyB->id,
            'name' => 'Empresa B',
        ]);
        $this->assertDatabaseCount('audit_log', 0);
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('companies-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
