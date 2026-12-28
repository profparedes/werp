<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\FileLink;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FileCenterSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_file_center_models_use_uuid_tenant_context_casts_and_relationships(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        $root = Folder::create(['name' => 'Documentos']);
        $child = Folder::create([
            'parent_id' => $root->id,
            'name' => 'Certificados',
        ]);

        $file = StoredFile::create([
            'folder_id' => $child->id,
            'name' => 'certificado.pdf',
            'storage_key' => "tenants/{$tenant->id}/".Str::uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
            'uploaded_by' => $user->id,
        ]);

        $entityId = (string) Str::uuid();
        $link = FileLink::create([
            'file_id' => $file->id,
            'entity_type' => 'operational',
            'entity_id' => $entityId,
        ]);

        foreach ([$root, $child, $file, $link] as $model) {
            $this->assertTrue(Str::isUuid($model->id));
            $this->assertFalse($model->incrementing);
            $this->assertSame($tenant->id, $model->tenant_id);
            $this->assertTrue($model->tenant->is($tenant));
        }

        $file->refresh();
        $link->refresh();

        $this->assertSame(2048, $file->size_bytes);
        $this->assertInstanceOf(Carbon::class, $file->created_at);
        $this->assertInstanceOf(Carbon::class, $link->created_at);
        $this->assertNull($link->updated_at);

        $this->assertTrue($child->parent->is($root));
        $this->assertCount(1, $root->children()->get());
        $this->assertTrue($root->children()->first()?->is($child));
        $this->assertCount(1, $child->files()->get());
        $this->assertTrue($child->files()->first()?->is($file));

        $this->assertTrue($file->folder?->is($child));
        $this->assertTrue($file->uploader?->is($user));
        $this->assertCount(1, $file->links()->get());
        $this->assertTrue($file->links()->first()?->is($link));

        $this->assertTrue($link->file->is($file));
        $this->assertSame('operational', $link->entity_type);
        $this->assertSame($entityId, $link->entity_id);

        $this->assertCount(2, $tenant->folders()->get());
        $this->assertCount(1, $tenant->files()->get());
        $this->assertCount(1, $tenant->fileLinks()->get());
        $this->assertCount(1, $user->uploadedFiles()->get());

        $this->assertDatabaseHas('folders', [
            'id' => $child->id,
            'tenant_id' => $tenant->id,
            'parent_id' => $root->id,
            'name' => 'Certificados',
        ]);
        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'tenant_id' => $tenant->id,
            'folder_id' => $child->id,
            'uploaded_by' => $user->id,
        ]);
        $this->assertDatabaseHas('file_links', [
            'id' => $link->id,
            'tenant_id' => $tenant->id,
            'file_id' => $file->id,
            'entity_type' => 'operational',
            'entity_id' => $entityId,
        ]);
    }

    public function test_global_scope_and_soft_delete_isolate_file_center_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $a = $this->createFileCenterChain($tenantA, 'A');
        $b = $this->createFileCenterChain($tenantB, 'B');

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        foreach ([Folder::class => [$a['folder'], $b['folder']], FileLink::class => [$a['link'], $b['link']]] as $class => [$own, $other]) {
            $this->assertSame(1, $class::query()->count());
            $this->assertTrue($class::query()->firstOrFail()->is($own));
            $this->assertFalse($class::query()->whereKey($other->id)->exists());
        }

        $this->assertSame(1, StoredFile::query()->count());
        $this->assertTrue(StoredFile::query()->firstOrFail()->is($a['file']));
        $this->assertFalse(StoredFile::query()->whereKey($b['file']->id)->exists());

        $a['file']->delete();

        $this->assertSoftDeleted('files', ['id' => $a['file']->id]);
        $this->assertSame(0, StoredFile::query()->count());
        $this->assertSame(1, StoredFile::withTrashed()->count());

        $context->clear();

        $this->assertSame(2, Folder::query()->count());
        $this->assertSame(2, FileLink::query()->count());
        $this->assertSame(1, StoredFile::query()->count());
        $this->assertSame(2, StoredFile::withTrashed()->count());
    }

    public function test_folder_uniqueness_handles_root_and_child_folders_per_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $rootA = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Projetos']);
        $rootB = Folder::create(['tenant_id' => $tenantB->id, 'name' => 'Projetos']);
        $childA = Folder::create([
            'tenant_id' => $tenantA->id,
            'parent_id' => $rootA->id,
            'name' => 'Certificados',
        ]);
        $otherChildA = Folder::create([
            'tenant_id' => $tenantA->id,
            'parent_id' => $rootA->id,
            'name' => 'Laudos',
        ]);
        $sameNameOtherParent = Folder::create([
            'tenant_id' => $tenantA->id,
            'parent_id' => $otherChildA->id,
            'name' => 'Certificados',
        ]);

        $this->assertTrue($rootB->exists);
        $this->assertTrue($childA->exists);
        $this->assertTrue($sameNameOtherParent->exists);

        $duplicates = [
            fn () => Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Projetos']),
            fn () => Folder::create([
                'tenant_id' => $tenantA->id,
                'parent_id' => $rootA->id,
                'name' => 'Certificados',
            ]),
        ];

        foreach ($duplicates as $createDuplicate) {
            $this->assertQueryException($createDuplicate, 'Era esperada uma violação de unicidade de pasta.');
        }
    }

    public function test_folder_module_key_is_unique_per_tenant_but_shared_across_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $folderA = Folder::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Operacional',
            'module_key' => 'operational',
        ]);
        $folderB = Folder::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Operacional',
            'module_key' => 'operational',
        ]);

        $this->assertTrue($folderA->exists);
        $this->assertTrue($folderB->exists);
        $this->assertSame('operational', $folderA->refresh()->module_key);

        $this->assertQueryException(
            fn () => Folder::create([
                'tenant_id' => $tenantA->id,
                'name' => 'Outra pasta operacional',
                'module_key' => 'operational',
            ]),
            'Era esperada uma violação do índice único parcial de module_key por tenant.'
        );
    }

    public function test_storage_key_and_file_link_uniqueness_constraints(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createFileCenterChain($tenant, 'UNIQ');
        $entityId = $chain['link']->entity_id;

        $otherFile = StoredFile::create([
            'tenant_id' => $tenant->id,
            'name' => 'laudo.pdf',
            'storage_key' => "tenants/{$tenant->id}/".Str::uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 512,
        ]);

        $otherType = FileLink::create([
            'tenant_id' => $tenant->id,
            'file_id' => $chain['file']->id,
            'entity_type' => 'rqs',
            'entity_id' => $entityId,
        ]);
        $otherFileLink = FileLink::create([
            'tenant_id' => $tenant->id,
            'file_id' => $otherFile->id,
            'entity_type' => $chain['link']->entity_type,
            'entity_id' => $entityId,
        ]);

        $this->assertTrue($otherType->exists);
        $this->assertTrue($otherFileLink->exists);

        $duplicates = [
            fn () => StoredFile::create([
                'tenant_id' => $tenant->id,
                'name' => 'duplicado.pdf',
                'storage_key' => $chain['file']->storage_key,
                'mime_type' => 'application/pdf',
                'size_bytes' => 100,
            ]),
            fn () => FileLink::create([
                'tenant_id' => $tenant->id,
                'file_id' => $chain['file']->id,
                'entity_type' => $chain['link']->entity_type,
                'entity_id' => $entityId,
            ]),
        ];

        foreach ($duplicates as $createDuplicate) {
            $this->assertQueryException($createDuplicate, 'Era esperada uma violação de unicidade de arquivo/vínculo.');
        }
    }

    public function test_file_link_restricts_file_deletion_and_foreign_keys_apply_expected_actions(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createFileCenterChain($tenant, 'FK');

        $this->assertQueryException(
            fn () => $chain['file']->forceDelete(),
            'Era esperado que a FK RESTRICT impedisse apagar um arquivo vinculado.'
        );

        $chain['link']->delete();
        $chain['file']->forceDelete();
        $this->assertDatabaseMissing('files', ['id' => $chain['file']->id]);

        $parentChain = $this->createFileCenterChain($tenant, 'CASCADE');
        $parentChain['folder']->delete();

        $this->assertDatabaseMissing('folders', ['id' => $parentChain['folder']->id]);
        $this->assertDatabaseHas('files', [
            'id' => $parentChain['file']->id,
            'folder_id' => null,
        ]);

        $userChain = $this->createFileCenterChain($tenant, 'USER');
        $userChain['user']->delete();

        $this->assertDatabaseHas('files', [
            'id' => $userChain['file']->id,
            'uploaded_by' => null,
        ]);

        $cascadeTenant = Tenant::factory()->create();
        $cascadeChain = $this->createFileCenterChain($cascadeTenant, 'TENANT');
        $cascadeTenant->delete();

        foreach (['folders', 'files', 'file_links'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $cascadeTenant->id)->count());
        }
        $this->assertDatabaseMissing('folders', ['id' => $cascadeChain['folder']->id]);
        $this->assertDatabaseMissing('files', ['id' => $cascadeChain['file']->id]);
        $this->assertDatabaseMissing('file_links', ['id' => $cascadeChain['link']->id]);
    }

    public function test_file_center_tables_have_expected_columns(): void
    {
        $expected = [
            'folders' => ['id', 'tenant_id', 'parent_id', 'name', 'created_at', 'updated_at', 'module_key'],
            'files' => ['id', 'tenant_id', 'folder_id', 'name', 'storage_key', 'mime_type', 'size_bytes', 'deleted_at', 'uploaded_by', 'created_at', 'updated_at'],
            'file_links' => ['id', 'tenant_id', 'file_id', 'entity_type', 'entity_id', 'created_at'],
        ];

        foreach ($expected as $table => $columns) {
            $this->assertSame($columns, DB::getSchemaBuilder()->getColumnListing($table));
        }
    }

    /**
     * @return array{
     *     user: User,
     *     folder: Folder,
     *     file: StoredFile,
     *     link: FileLink
     * }
     */
    private function createFileCenterChain(Tenant $tenant, string $suffix): array
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        $folder = Folder::create([
            'tenant_id' => $tenant->id,
            'name' => "Pasta {$suffix}",
        ]);

        $file = StoredFile::create([
            'tenant_id' => $tenant->id,
            'folder_id' => $folder->id,
            'name' => "arquivo-{$suffix}.pdf",
            'storage_key' => "tenants/{$tenant->id}/{$suffix}-".Str::uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'uploaded_by' => $user->id,
        ]);

        $link = FileLink::create([
            'tenant_id' => $tenant->id,
            'file_id' => $file->id,
            'entity_type' => 'equipments',
            'entity_id' => (string) Str::uuid(),
        ]);

        return compact('user', 'folder', 'file', 'link');
    }

    private function assertQueryException(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail($message);
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
