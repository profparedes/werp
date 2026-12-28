<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Catalog\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;

class ModuleFolderApiTest extends TestCase
{
    use FileCenterTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('storage.disk', 'supabase');
        Storage::fake('supabase');
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_ensure_module_requires_authentication_and_write_permission(): void
    {
        $this->postJson('/api/folders/ensure-module', ['module_key' => 'operational'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $tenant = Tenant::factory()->create();
        $viewerToken = $this->tokenFor($tenant, UserRole::Viewer);

        $this->asToken($viewerToken)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'operational'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $token = $this->tokenFor($tenant, $role);

            $response = $this->asToken($token)
                ->postJson('/api/folders/ensure-module', ['module_key' => 'operational']);

            $this->assertContains($response->status(), [200, 201]);
            $response->assertJsonPath('data.module_key', 'operational')
                ->assertJsonPath('data.name', 'Operacional');
        }

        $this->assertDatabaseCount('folders', 1);
    }

    public function test_ensure_module_creates_and_reuses_the_root_folder_for_all_twelve_modules(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            $first = $this->asToken($token)
                ->postJson('/api/folders/ensure-module', ['module_key' => $module->key->value]);

            $first->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id)
                ->assertJsonPath('data.parent_id', null)
                ->assertJsonPath('data.name', $module->filesFolder)
                ->assertJsonPath('data.module_key', $module->key->value);

            $folderId = $first->json('data.id');

            $second = $this->asToken($token)
                ->postJson('/api/folders/ensure-module', ['module_key' => $module->key->value]);

            $second->assertOk()
                ->assertJsonPath('data.id', $folderId)
                ->assertJsonPath('data.module_key', $module->key->value);

            $this->assertSame(1, Folder::query()->where('module_key', $module->key->value)->count());
            $this->assertDatabaseHas('folders', [
                'id' => $folderId,
                'tenant_id' => $tenant->id,
                'module_key' => $module->key->value,
                'name' => $module->filesFolder,
                'parent_id' => null,
            ]);
        }

        $this->assertSame(12, Folder::query()->count());
        $this->assertSame(
            12,
            AuditLog::withoutGlobalScope('tenant')
                ->where('entity_type', 'folders')
                ->where('action', 'create')
                ->count(),
        );

        $this->asToken($token)->postJson('/api/folders/ensure-module', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['module_key'], 'error.details');

        $this->asToken($token)->postJson('/api/folders/ensure-module', ['module_key' => 'unknown'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['module_key'], 'error.details');
    }

    public function test_ensure_module_syncs_name_with_catalog_and_keeps_module_key(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('module-folder-rename')->plainTextToken;

        $folder = Folder::create([
            'tenant_id' => $tenant->id,
            'name' => 'Nome antigo',
            'module_key' => 'operational',
        ]);

        $response = $this->asToken($token)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'operational']);

        $response->assertOk()
            ->assertJsonPath('data.id', $folder->id)
            ->assertJsonPath('data.name', 'Operacional')
            ->assertJsonPath('data.module_key', 'operational');

        $this->assertDatabaseHas('folders', [
            'id' => $folder->id,
            'name' => 'Operacional',
            'module_key' => 'operational',
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_id', $folder->id)
            ->sole();
        $this->assertSame('folders', $audit->entity_type);
        $this->assertSame('update', $audit->action->value);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => ['name' => 'Nome antigo'],
            'after' => ['name' => 'Operacional'],
        ], $audit->diff);
    }

    public function test_ensure_module_isolates_tenants_and_rejects_an_unrelated_root_folder_with_the_same_name(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $folderA = $this->asToken($tokenA)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'operational']);
        $folderA->assertCreated();
        $folderAId = $folderA->json('data.id');

        $folderB = $this->asToken($tokenB)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'operational']);
        $folderB->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenantB->id);
        $this->assertNotSame($folderAId, $folderB->json('data.id'));

        $this->assertSame(2, Folder::withoutGlobalScopes()->where('module_key', 'operational')->count());
        $this->assertSame(1, Folder::withoutGlobalScopes()->where('id', $folderAId)->where('tenant_id', $tenantA->id)->count());

        $tenantC = Tenant::factory()->create();
        $tokenC = $this->tokenFor($tenantC);
        Folder::create(['tenant_id' => $tenantC->id, 'name' => 'Projetos']);

        $this->asToken($tokenC)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'projects'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT');

        $this->assertSame(1, Folder::withoutGlobalScopes()->where('tenant_id', $tenantC->id)->count());
    }

    public function test_file_can_be_moved_to_module_folder_and_vincular_regression_rules_still_hold(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 900,
        ]);
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('module-folder-move')->plainTextToken;
        $foreignFolder = Folder::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Operacional',
            'module_key' => 'operational',
        ]);
        $rootFolder = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Raiz']);
        $file = $this->createStoredFile($tenant, ['folder_id' => $rootFolder->id]);

        $ensure = $this->asToken($token)
            ->postJson('/api/folders/ensure-module', ['module_key' => 'operational']);
        $ensure->assertCreated();
        $moduleFolderId = $ensure->json('data.id');

        $move = $this->asToken($token)->patchJson("/api/files/{$file->id}", [
            'folder_id' => $moduleFolderId,
        ]);

        $move->assertOk()
            ->assertJsonPath('data.id', $file->id)
            ->assertJsonPath('data.folder_id', $moduleFolderId);

        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'folder_id' => $moduleFolderId,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('entity_id', $file->id)
            ->where('action', 'update')
            ->sole();
        $this->assertSame([
            'before' => ['folder_id' => $rootFolder->id],
            'after' => ['folder_id' => $moduleFolderId],
        ], $audit->diff);

        $this->asToken($token)->patchJson("/api/files/{$file->id}", [
            'folder_id' => $foreignFolder->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['folder_id'], 'error.details');

        $company = Company::factory()->for($tenant)->create();

        $link = $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ]);
        $link->assertCreated()->assertJsonPath('data.entity_id', $company->id);

        $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $file->id,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ])->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT');

        $this->assertSame(1, FileLink::query()->where('file_id', $file->id)->count());

        $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'grande.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 200,
        ])->assertStatus(413)
            ->assertJsonPath('error.code', 'STORAGE_QUOTA_EXCEEDED');

        $viewerToken = $this->tokenFor($tenant, UserRole::Viewer);
        $this->asToken($viewerToken)->patchJson("/api/files/{$file->id}", [
            'folder_id' => $rootFolder->id,
        ])->assertForbidden();
    }
}
