<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\FileLink;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Welder;
use App\Services\TenantContext;
use App\Support\Catalog\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;

class FileLinkApiTest extends TestCase
{
    use FileCenterTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('storage.disk', 'supabase');
        config()->set('storage.url_ttl_seconds', 900);
        config()->set('storage.max_upload_bytes', 20971520);

        Storage::fake('supabase');
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_file_link_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson("/api/file-links?entity_type=companies&entity_id={$id}")->assertUnauthorized();
        $this->postJson('/api/file-links', [])->assertUnauthorized();
        $this->deleteJson("/api/file-links/{$id}")->assertUnauthorized();
        $this->deleteJson("/api/file-links?fileId={$id}&entityType=companies&entityId={$id}")->assertUnauthorized();
        $this->getJson("/api/files/{$id}/links")->assertUnauthorized();
    }

    public function test_store_links_a_file_to_entities_of_all_twelve_modules_with_metadata_and_audit(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('file-links-all-modules')->plainTextToken;
        $file = $this->createStoredFile($tenant, ['name' => 'laudo.pdf']);
        $catalog = app(ModuleCatalog::class);

        $entities = [
            'companies' => Company::factory()->create(['tenant_id' => $tenant->id]),
            'projects' => Project::factory()->create(['tenant_id' => $tenant->id]),
            'welders' => Welder::factory()->create(['tenant_id' => $tenant->id]),
            'rqs' => Rqs::factory()->create(['tenant_id' => $tenant->id]),
            'inspectors' => Inspector::factory()->create(['tenant_id' => $tenant->id]),
            'equipments' => Equipment::factory()->create(['tenant_id' => $tenant->id]),
            'consumables' => Consumable::factory()->create(['tenant_id' => $tenant->id]),
            'rqps' => Rqps::factory()->create(['tenant_id' => $tenant->id]),
            'eps' => Eps::factory()->create(['tenant_id' => $tenant->id]),
            'ieis' => Ieis::factory()->create(['tenant_id' => $tenant->id]),
            'joints' => Joint::factory()->create(['tenant_id' => $tenant->id]),
            'inspections' => Inspection::factory()->create(['tenant_id' => $tenant->id]),
        ];

        foreach ($entities as $entityType => $entity) {
            $definition = $catalog->get($entityType);
            $response = $this->asToken($token)->postJson('/api/file-links', [
                'file_id' => $file->id,
                'entity_type' => $entityType,
                'entity_id' => $entity->id,
            ]);

            $response->assertCreated()
                ->assertJsonPath('data.file_id', $file->id)
                ->assertJsonPath('data.entity_type', $entityType)
                ->assertJsonPath('data.entity_id', $entity->id)
                ->assertJsonPath('data.module_label', $definition->label)
                ->assertJsonPath('data.module_singular_label', $definition->singularLabel)
                ->assertJsonPath('data.file.id', $file->id)
                ->assertJsonPath('data.file.name', 'laudo.pdf');

            $entityLabel = (string) $response->json('data.entity_label');
            $this->assertNotSame('', $entityLabel);

            $identifier = (string) ($entity->getAttribute('code') ?? $entity->getAttribute('name') ?? '');
            if ($identifier !== '') {
                $this->assertStringContainsString($identifier, $entityLabel);
            }
        }

        $this->assertSame(12, FileLink::withoutGlobalScopes()->count());
        $this->assertSame(12, AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'file_links')
            ->where('action', 'create')
            ->count());

        $firstLinkId = FileLink::withoutGlobalScopes()->orderBy('id')->value('id');
        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'file_links')
            ->where('entity_id', $firstLinkId)
            ->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame(['before' => null, 'after' => $audit->diff['after']], $audit->diff);
        $this->assertSame(
            ['entity_id', 'entity_type', 'file_id'],
            array_keys($audit->diff['after']),
        );
    }

    public function test_link_validation_rejects_invalid_module_foreign_tenant_and_deleted_or_missing_entities(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $fileA = $this->createStoredFile($tenantA, ['name' => 'a.pdf']);
        $fileB = $this->createStoredFile($tenantB, ['name' => 'b.pdf']);
        $companyA = Company::factory()->create(['tenant_id' => $tenantA->id]);
        $companyB = Company::factory()->create(['tenant_id' => $tenantB->id]);
        $deletedCompany = Company::factory()->create(['tenant_id' => $tenantA->id]);
        $deletedCompany->delete();

        $invalidModule = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'documents',
            'entity_id' => $companyA->id,
        ]);
        $invalidModule->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('entity_type', $invalidModule->json('error.details'));

        $missingFile = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => (string) Str::uuid(),
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ]);
        $missingFile->assertUnprocessable();
        $this->assertArrayHasKey('file_id', $missingFile->json('error.details'));

        $foreignFile = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $fileB->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ]);
        $foreignFile->assertUnprocessable();
        $this->assertArrayHasKey('file_id', $foreignFile->json('error.details'));

        $foreignEntity = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => $companyB->id,
        ]);
        $foreignEntity->assertUnprocessable();
        $this->assertArrayHasKey('entity_id', $foreignEntity->json('error.details'));

        $deletedEntity = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => $deletedCompany->id,
        ]);
        $deletedEntity->assertUnprocessable();
        $this->assertArrayHasKey('entity_id', $deletedEntity->json('error.details'));

        $missingEntity = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => (string) Str::uuid(),
        ]);
        $missingEntity->assertUnprocessable();
        $this->assertArrayHasKey('entity_id', $missingEntity->json('error.details'));

        $empty = $this->asToken($tokenA)->postJson('/api/file-links', []);
        $empty->assertUnprocessable();
        foreach (['file_id', 'entity_type', 'entity_id'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $this->assertDatabaseCount('file_links', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_duplicate_link_returns_409_and_links_remain_unique(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $file = $this->createStoredFile($tenant);
        $company = Company::factory()->create(['tenant_id' => $tenant->id]);
        $payload = [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ];

        $this->asToken($token)->postJson('/api/file-links', $payload)->assertCreated();

        $this->asToken($token)->postJson('/api/file-links', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.details.file_id', $file->id)
            ->assertJsonPath('error.details.entity_type', 'companies')
            ->assertJsonPath('error.details.entity_id', $company->id);

        $this->assertSame(1, FileLink::withoutGlobalScopes()->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->count());
    }

    public function test_list_links_by_entity_and_by_file_returns_metadata_and_isolates_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $file1 = $this->createStoredFile($tenantA, ['name' => 'laudo-1.pdf']);
        $file2 = $this->createStoredFile($tenantA, ['name' => 'laudo-2.pdf']);
        $fileB = $this->createStoredFile($tenantB, ['name' => 'externo.pdf']);
        $companyA = Company::factory()->create(['tenant_id' => $tenantA->id, 'name' => 'Empresa A']);
        $companyB = Company::factory()->create(['tenant_id' => $tenantB->id, 'name' => 'Empresa B']);

        $link1 = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $file1->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ])->assertCreated()->json('data.id');
        $link2 = $this->asToken($tokenA)->postJson('/api/file-links', [
            'file_id' => $file2->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ])->assertCreated()->json('data.id');
        $linkB = $this->asToken($tokenB)->postJson('/api/file-links', [
            'file_id' => $fileB->id,
            'entity_type' => 'companies',
            'entity_id' => $companyB->id,
        ])->assertCreated()->json('data.id');

        $byEntity = $this->asToken($tokenA)->getJson(
            "/api/file-links?entity_type=companies&entity_id={$companyA->id}"
        );
        $byEntity->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'file_id',
                        'entity_type',
                        'module_label',
                        'module_singular_label',
                        'entity_id',
                        'entity_label',
                        'created_at',
                        'file' => [
                            'id',
                            'tenant_id',
                            'folder_id',
                            'name',
                            'mime_type',
                            'size_bytes',
                            'uploaded_by',
                            'created_at',
                            'updated_at',
                        ],
                    ],
                ],
                'meta' => ['total'],
            ]);

        $returnedIds = array_column($byEntity->json('data'), 'id');
        sort($returnedIds);
        $expectedIds = [$link1, $link2];
        sort($expectedIds);
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertSame('Empresa A', $byEntity->json('data.0.entity_label'));
        $this->assertSame('Empresas', $byEntity->json('data.0.module_label'));
        $this->assertSame('Empresa', $byEntity->json('data.0.module_singular_label'));

        $byFile = $this->asToken($tokenA)->getJson("/api/files/{$file1->id}/links");
        $byFile->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $link1)
            ->assertJsonPath('data.0.file_id', $file1->id)
            ->assertJsonPath('data.0.entity_id', $companyA->id)
            ->assertJsonPath('data.0.entity_label', 'Empresa A')
            ->assertJsonPath('data.0.module_label', 'Empresas');
        $this->assertArrayNotHasKey('file', $byFile->json('data.0'));

        $this->asToken($tokenA)->getJson("/api/file-links?entity_type=companies&entity_id={$companyB->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->asToken($tokenB)->getJson("/api/file-links?entity_type=companies&entity_id={$companyB->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $linkB);

        $this->asToken($tokenA)->getJson('/api/file-links')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->asToken($tokenA)->getJson("/api/file-links?entity_type=invalid&entity_id={$companyA->id}")
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->asToken($tokenB)->getJson("/api/files/{$file1->id}/links")->assertNotFound();
        $this->asToken($tokenA)->getJson("/api/files/{$fileB->id}/links")->assertNotFound();

        $file1->delete();
        $this->asToken($tokenA)->getJson("/api/files/{$file1->id}/links")->assertNotFound();
        $this->assertSame(3, FileLink::withoutGlobalScopes()->count());
        $this->assertSame(1, StoredFile::withoutGlobalScopes()->whereNotNull('deleted_at')->count());
    }

    public function test_delete_link_by_id_and_by_query_removes_only_the_link_and_audits(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('file-links-delete')->plainTextToken;
        $file = $this->createStoredFile($tenant);
        $company = Company::factory()->create(['tenant_id' => $tenant->id]);

        $linkId = $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ])->assertCreated()->json('data.id');

        $this->asToken($token)->deleteJson("/api/file-links/{$linkId}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('file_links', ['id' => $linkId]);
        $this->assertDatabaseHas('files', ['id' => $file->id, 'deleted_at' => null]);

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'file_links')
            ->where('entity_id', $linkId)
            ->where('action', 'delete')
            ->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'entity_id' => $company->id,
                'entity_type' => 'companies',
                'file_id' => $file->id,
            ],
            'after' => null,
        ], $audit->diff);

        // Remoção pela chave composta em camelCase (contrato do ticket).
        $secondLinkId = $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ])->assertCreated()->json('data.id');

        $query = http_build_query([
            'fileId' => $file->id,
            'entityType' => 'companies',
            'entityId' => $company->id,
        ]);
        $this->asToken($token)->deleteJson("/api/file-links?{$query}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('file_links', ['id' => $secondLinkId]);

        // Também aceita snake_case.
        $thirdLinkId = $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ])->assertCreated()->json('data.id');

        $snakeQuery = http_build_query([
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ]);
        $this->asToken($token)->deleteJson("/api/file-links?{$snakeQuery}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('file_links', ['id' => $thirdLinkId]);

        $this->assertSame(0, FileLink::withoutGlobalScopes()->count());
        $this->assertDatabaseHas('files', ['id' => $file->id, 'deleted_at' => null]);

        $this->asToken($token)->deleteJson('/api/file-links/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->asToken($token)->deleteJson('/api/file-links?fileId='.$file->id)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_viewer_is_read_only_write_roles_can_link_and_tenants_are_isolated(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $adminToken = $this->tokenFor($tenantA, UserRole::Admin);
        $tokenB = $this->tokenFor($tenantB, UserRole::Admin);

        $fileA = $this->createStoredFile($tenantA, ['name' => 'a.pdf']);
        $fileB = $this->createStoredFile($tenantB, ['name' => 'b.pdf']);
        $companyA = Company::factory()->create(['tenant_id' => $tenantA->id, 'name' => 'A']);
        $companyB = Company::factory()->create(['tenant_id' => $tenantB->id, 'name' => 'B']);

        $initialLinkId = $this->asToken($adminToken)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ])->assertCreated()->json('data.id');

        $viewer = User::factory()->for($tenantA)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('file-links-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson("/api/file-links?entity_type=companies&entity_id={$companyA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/files/{$fileA->id}/links")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->asToken($viewerToken)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
        $this->asToken($viewerToken)->deleteJson("/api/file-links/{$initialLinkId}")
            ->assertForbidden();
        $this->asToken($viewerToken)->deleteJson(
            "/api/file-links?fileId={$fileA->id}&entityType=companies&entityId={$companyA->id}",
        )->assertForbidden();

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $company = Company::factory()->create(['tenant_id' => $tenantA->id]);
            $token = $this->tokenFor($tenantA, $role);

            $this->asToken($token)->postJson('/api/file-links', [
                'file_id' => $fileA->id,
                'entity_type' => 'companies',
                'entity_id' => $company->id,
            ])->assertCreated();
        }

        $this->assertSame(4, FileLink::withoutGlobalScopes()->count());
        $this->assertSame(4, AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'file_links')
            ->where('action', 'create')
            ->count());

        $this->asToken($tokenB)->deleteJson("/api/file-links/{$initialLinkId}")->assertNotFound();
        $this->asToken($tokenB)->deleteJson(
            "/api/file-links?fileId={$fileA->id}&entityType=companies&entityId={$companyA->id}",
        )->assertNotFound();
        $this->asToken($tokenB)->postJson('/api/file-links', [
            'file_id' => $fileA->id,
            'entity_type' => 'companies',
            'entity_id' => $companyB->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['file_id'], 'error.details');
        $this->asToken($tokenB)->postJson('/api/file-links', [
            'file_id' => $fileB->id,
            'entity_type' => 'companies',
            'entity_id' => $companyA->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['entity_id'], 'error.details');

        $this->assertDatabaseHas('file_links', ['id' => $initialLinkId]);
    }
}
