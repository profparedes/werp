<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Folder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;

class FolderApiTest extends TestCase
{
    use FileCenterTestHelpers;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_folder_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/folders')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->postJson('/api/folders', ['name' => 'Documentos'])
            ->assertUnauthorized();
        $this->patchJson("/api/folders/{$id}", ['name' => 'Novo'])
            ->assertUnauthorized();
        $this->deleteJson("/api/folders/{$id}")
            ->assertUnauthorized();
    }

    public function test_index_returns_a_flat_tenant_folder_list_sorted_by_name(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $root = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Beta']);
        $child = Folder::create([
            'tenant_id' => $tenantA->id,
            'parent_id' => $root->id,
            'name' => 'Alpha filha',
        ]);
        $anotherRoot = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Alfa']);
        Folder::create(['tenant_id' => $tenantB->id, 'name' => 'Pasta de outro tenant']);

        $response = $this->asToken($tokenA)->getJson('/api/folders');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 3)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $anotherRoot->id)
            ->assertJsonPath('data.0.name', 'Alfa')
            ->assertJsonPath('data.0.parent_id', null)
            ->assertJsonPath('data.1.name', 'Alpha filha')
            ->assertJsonPath('data.1.parent_id', $root->id)
            ->assertJsonPath('data.2.id', $root->id)
            ->assertJsonPath('data.2.name', 'Beta')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'parent_id',
                        'name',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);
        $this->assertSame($tenantA->id, $response->json('data.0.tenant_id'));
        $this->assertArrayNotHasKey('children', $response->json('data.0'));
        $this->assertTrue(Str::isUuid($child->id));
    }

    public function test_store_creates_root_and_child_folders_with_audit_and_validates_uniqueness_and_parent(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('folders-store')->plainTextToken;
        $foreignFolder = Folder::create(['tenant_id' => $otherTenant->id, 'name' => 'Externa']);

        $rootResponse = $this->asToken($token)->postJson('/api/folders', [
            'name' => 'Documentos',
            'tenant_id' => $otherTenant->id,
        ]);

        $rootResponse->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Documentos')
            ->assertJsonPath('data.parent_id', null);
        $rootId = $rootResponse->json('data.id');

        $childResponse = $this->asToken($token)->postJson('/api/folders', [
            'name' => 'Certificados',
            'parent_id' => $rootId,
        ]);
        $childResponse->assertCreated()
            ->assertJsonPath('data.name', 'Certificados')
            ->assertJsonPath('data.parent_id', $rootId);

        $this->assertDatabaseHas('folders', [
            'id' => $rootId,
            'tenant_id' => $tenant->id,
            'name' => 'Documentos',
            'parent_id' => null,
        ]);
        $this->assertDatabaseHas('folders', [
            'id' => $childResponse->json('data.id'),
            'tenant_id' => $tenant->id,
            'parent_id' => $rootId,
        ]);

        $rootAudit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_id', $rootId)
            ->sole();
        $this->assertSame('folders', $rootAudit->entity_type);
        $this->assertSame('create', $rootAudit->action->value);
        $this->assertSame($user->id, $rootAudit->user_id);
        $this->assertSame([
            'before' => null,
            'after' => [
                'name' => 'Documentos',
                'parent_id' => null,
            ],
        ], $rootAudit->diff);

        $this->asToken($token)->postJson('/api/folders', ['name' => 'Documentos'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['name'], 'error.details');

        $this->asToken($token)->postJson('/api/folders', [
            'name' => 'Certificados',
            'parent_id' => $rootId,
        ])->assertUnprocessable()->assertJsonValidationErrors(['name'], 'error.details');

        $this->asToken($token)->postJson('/api/folders', [
            'name' => 'Outra',
            'parent_id' => $foreignFolder->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['parent_id'], 'error.details');

        $this->asToken($token)->postJson('/api/folders', [
            'name' => 'Outra',
            'parent_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['parent_id'], 'error.details');

        $this->asToken($token)->postJson('/api/folders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'error.details');
    }

    public function test_update_renames_and_moves_folder_audits_diff_and_rejects_cycles_and_duplicates(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('folders-update')->plainTextToken;

        $root = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Raiz']);
        $folder = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Antiga']);
        $sibling = Folder::create(['tenant_id' => $tenant->id, 'parent_id' => $root->id, 'name' => 'Irmã']);
        $otherRoot = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Outra raiz']);
        $foreign = Folder::create(['tenant_id' => $otherTenant->id, 'name' => 'Externa']);

        $response = $this->asToken($token)->patchJson("/api/folders/{$folder->id}", [
            'name' => 'Nova',
            'parent_id' => $root->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $folder->id)
            ->assertJsonPath('data.name', 'Nova')
            ->assertJsonPath('data.parent_id', $root->id);

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_id', $folder->id)
            ->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame([
            'before' => [
                'name' => 'Antiga',
                'parent_id' => null,
            ],
            'after' => [
                'name' => 'Nova',
                'parent_id' => $root->id,
            ],
        ], $audit->diff);

        $this->asToken($token)->patchJson("/api/folders/{$root->id}", ['parent_id' => $root->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id'], 'error.details');

        $this->asToken($token)->patchJson("/api/folders/{$root->id}", ['parent_id' => $folder->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id'], 'error.details');

        $this->asToken($token)->patchJson("/api/folders/{$folder->id}", ['name' => 'Irmã'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'error.details');

        $this->asToken($token)->patchJson("/api/folders/{$root->id}", ['name' => $otherRoot->name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'error.details');

        $this->asToken($token)->patchJson("/api/folders/{$folder->id}", ['parent_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id'], 'error.details');

        $this->asToken($token)->patchJson("/api/folders/{$foreign->id}", ['name' => 'Invasão'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertDatabaseHas('folders', [
            'id' => $folder->id,
            'name' => 'Nova',
            'parent_id' => $root->id,
        ]);
        $this->assertDatabaseHas('folders', [
            'id' => $sibling->id,
            'name' => 'Irmã',
            'parent_id' => $root->id,
        ]);
    }

    public function test_destroy_blocks_folders_with_children_or_active_files_and_deletes_empty_folders(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('folders-delete')->plainTextToken;

        $withChild = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Com subpasta']);
        Folder::create([
            'tenant_id' => $tenant->id,
            'parent_id' => $withChild->id,
            'name' => 'Filha',
        ]);

        $withFile = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Com arquivo']);
        $file = $this->createStoredFile($tenant, ['folder_id' => $withFile->id]);

        $this->asToken($token)->deleteJson("/api/folders/{$withChild->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.details.dependents.folders', 1)
            ->assertJsonPath('error.details.dependents.files', 0);

        $this->asToken($token)->deleteJson("/api/folders/{$withFile->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.details.dependents.folders', 0)
            ->assertJsonPath('error.details.dependents.files', 1);

        $this->assertDatabaseHas('folders', ['id' => $withChild->id]);
        $this->assertDatabaseHas('folders', ['id' => $withFile->id]);

        // Após soft delete do arquivo, a pasta sem outros dependentes pode ser removida.
        $file->delete();

        $this->asToken($token)->deleteJson("/api/folders/{$withFile->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('folders', ['id' => $withFile->id]);
        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_id', $withFile->id)
            ->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame([
            'before' => [
                'name' => 'Com arquivo',
                'parent_id' => null,
            ],
            'after' => null,
        ], $audit->diff);
        $this->assertDatabaseHas('files', ['id' => $file->id, 'folder_id' => null]);
        $this->assertSoftDeleted('files', ['id' => $file->id]);
    }

    public function test_viewer_is_read_only_write_roles_can_write_and_tenants_are_isolated(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $folderA = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Compartilhada']);
        $folderB = Folder::create(['tenant_id' => $tenantB->id, 'name' => 'Privada B']);
        $viewer = User::factory()->for($tenantA)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('folders-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/folders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $folderA->id);

        $this->asToken($viewerToken)->postJson('/api/folders', ['name' => 'Sem permissão'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
        $this->asToken($viewerToken)->patchJson("/api/folders/{$folderA->id}", ['name' => 'Sem permissão'])
            ->assertForbidden();
        $this->asToken($viewerToken)->deleteJson("/api/folders/{$folderA->id}")
            ->assertForbidden();

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $token = $this->tokenFor($tenantA, $role);

            $this->asToken($token)->postJson('/api/folders', [
                'name' => 'Pasta '.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenantA->id);
        }

        $tokenB = $this->tokenFor($tenantB);
        $this->asToken($tokenB)->getJson('/api/folders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $folderB->id);
        $this->asToken($tokenB)->patchJson("/api/folders/{$folderA->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenB)->deleteJson("/api/folders/{$folderA->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('folders', ['id' => $folderA->id, 'name' => 'Compartilhada']);
        $this->assertSame(5, Folder::withoutGlobalScopes()->count());
    }
}
