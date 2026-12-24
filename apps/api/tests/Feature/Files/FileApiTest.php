<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Files\StorageKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;

class FileApiTest extends TestCase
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
        Carbon::setTestNow();
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_file_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();

        $this->getJson('/api/files')->assertUnauthorized();
        $this->postJson('/api/files/upload-url', [
            'name' => 'a.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 10,
        ])->assertUnauthorized();
        $this->postJson('/api/files', [])->assertUnauthorized();
        $this->patchJson("/api/files/{$id}", ['name' => 'b.pdf'])->assertUnauthorized();
        $this->getJson("/api/files/{$id}/url")->assertUnauthorized();
        $this->deleteJson("/api/files/{$id}")->assertUnauthorized();
        $this->getJson("/api/files/{$id}/links")->assertUnauthorized();
    }

    public function test_upload_url_validates_input_and_returns_the_signed_put_contract(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $response = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'Certificado.pdf',
            'mime_type' => ' Application/PDF ; charset=binary',
            'size_bytes' => 2048,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'file_id',
                    'storage_key',
                    'name',
                    'mime_type',
                    'size_bytes',
                    'url',
                    'method',
                    'headers',
                    'expires_in',
                    'expires_at',
                    'max_size_bytes',
                ],
            ]);

        $data = $response->json('data');
        $this->assertTrue(Str::isUuid($data['file_id']));
        $this->assertSame(
            "tenants/{$tenant->id}/{$data['file_id']}.pdf",
            $data['storage_key'],
        );
        $this->assertSame(StorageKey::fileIdFromKey($data['storage_key']), $data['file_id']);
        $this->assertSame('Certificado.pdf', $data['name']);
        $this->assertSame(StorageKey::MIME_PDF, $data['mime_type']);
        $this->assertSame(2048, $data['size_bytes']);
        $this->assertSame('PUT', $data['method']);
        $this->assertSame(['Content-Type' => StorageKey::MIME_PDF], $data['headers']);
        $this->assertSame(900, $data['expires_in']);
        $this->assertSame(2048, $data['max_size_bytes']);
        $this->assertStringContainsString($data['storage_key'], $data['url']);
        $this->assertNotEmpty($data['url']);
        $this->assertTrue(Carbon::parse($data['expires_at'])->between(
            now()->addSeconds(895),
            now()->addSeconds(905),
        ));
        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseCount('audit_log', 0);

        $empty = $this->asToken($token)->postJson('/api/files/upload-url', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['name', 'mime_type', 'size_bytes'] as $field) {
            $this->assertArrayHasKey($field, $empty->json('error.details'));
        }

        $invalidMime = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'script.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 10,
        ]);
        $invalidMime->assertUnprocessable();
        $this->assertArrayHasKey('mime_type', $invalidMime->json('error.details'));

        $invalidSize = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'vazio.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 0,
        ]);
        $invalidSize->assertUnprocessable();
        $this->assertArrayHasKey('size_bytes', $invalidSize->json('error.details'));

        $tooLarge = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'grande.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 20971521,
        ]);
        $tooLarge->assertUnprocessable();
        $this->assertArrayHasKey('size_bytes', $tooLarge->json('error.details'));
    }

    public function test_confirm_creates_file_updates_quota_and_audits(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 5000,
            'storage_used_bytes' => 100,
        ]);
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('files-confirm')->plainTextToken;
        $folder = Folder::create(['tenant_id' => $tenant->id, 'name' => 'Certificados']);
        $content = 'PDF-CONTENT-123';

        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'Laudo final.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');

        $this->assertDatabaseCount('files', 0);

        Storage::disk('supabase')->put($upload['storage_key'], $content);

        $confirm = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'Laudo final.pdf',
            'folder_id' => $folder->id,
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);

        $confirm->assertCreated()
            ->assertJsonPath('data.id', $upload['file_id'])
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.folder_id', $folder->id)
            ->assertJsonPath('data.name', 'Laudo final.pdf')
            ->assertJsonPath('data.mime_type', StorageKey::MIME_PDF)
            ->assertJsonPath('data.size_bytes', strlen($content))
            ->assertJsonPath('data.uploaded_by', $user->id)
            ->assertJsonStructure([
                'data' => [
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
            ]);

        $this->assertArrayNotHasKey('storage_key', $confirm->json('data'));
        $this->assertDatabaseHas('files', [
            'id' => $upload['file_id'],
            'tenant_id' => $tenant->id,
            'folder_id' => $folder->id,
            'name' => 'Laudo final.pdf',
            'storage_key' => $upload['storage_key'],
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
            'uploaded_by' => $user->id,
        ]);

        $tenant->refresh();
        $this->assertSame(100 + strlen($content), $tenant->storage_used_bytes);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('files', $audit->entity_type);
        $this->assertSame($upload['file_id'], $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'folder_id' => $folder->id,
                'mime_type' => StorageKey::MIME_PDF,
                'name' => 'Laudo final.pdf',
                'size_bytes' => strlen($content),
                'storage_key' => $upload['storage_key'],
                'uploaded_by' => $user->id,
            ],
        ], $audit->diff);
    }

    public function test_confirm_validates_storage_object_metadata_key_and_duplicates(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);
        $otherFolder = Folder::create(['tenant_id' => $otherTenant->id, 'name' => 'Externa']);
        $content = 'conteudo-ok';

        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');

        // Objeto ainda não enviado ao Storage.
        $missing = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $missing->assertUnprocessable();
        $this->assertArrayHasKey('storage_key', $missing->json('error.details'));

        // Objeto com tamanho diferente do confirmado.
        Storage::disk('supabase')->put($upload['storage_key'], 'abc');
        $mismatch = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $mismatch->assertUnprocessable();
        $this->assertArrayHasKey('size_bytes', $mismatch->json('error.details'));

        // storage_key de outro tenant, file_id divergente, MIME divergente e folder de outro tenant.
        $tamperedKey = StorageKey::generateWithId($otherTenant->id, $upload['file_id'], StorageKey::MIME_PDF);
        $wrongTenantKey = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $tamperedKey,
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $wrongTenantKey->assertUnprocessable();
        $this->assertArrayHasKey('storage_key', $wrongTenantKey->json('error.details'));

        $wrongFileIdKey = $this->asToken($token)->postJson('/api/files', [
            'file_id' => (string) Str::uuid(),
            'storage_key' => $upload['storage_key'],
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $wrongFileIdKey->assertUnprocessable();
        $this->assertArrayHasKey('storage_key', $wrongFileIdKey->json('error.details'));

        $pngKey = StorageKey::generateWithId($tenant->id, $upload['file_id'], StorageKey::MIME_PNG);
        $wrongMime = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $pngKey,
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $wrongMime->assertUnprocessable();
        $this->assertArrayHasKey('storage_key', $wrongMime->json('error.details'));

        Storage::disk('supabase')->put($upload['storage_key'], $content);
        $wrongFolder = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'laudo.pdf',
            'folder_id' => $otherFolder->id,
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $wrongFolder->assertUnprocessable();
        $this->assertArrayHasKey('folder_id', $wrongFolder->json('error.details'));

        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseCount('audit_log', 0);

        $payload = [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'laudo.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ];

        $this->asToken($token)->postJson('/api/files', $payload)->assertCreated();
        $this->asToken($token)->postJson('/api/files', $payload)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT');
        $this->assertDatabaseCount('files', 1);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_index_filters_by_folder_and_root_searches_paginates_sorts_and_isolates_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $folderA = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Pasta A']);
        $folderB = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Pasta B']);
        $folderOther = Folder::create(['tenant_id' => $tenantB->id, 'name' => 'Pasta B']);

        $rootFile = $this->createStoredFile($tenantA, [
            'name' => 'Laudo raiz.pdf',
            'size_bytes' => 100,
        ]);
        $certFile = $this->createStoredFile($tenantA, [
            'folder_id' => $folderA->id,
            'name' => 'Certificado soldador.pdf',
            'size_bytes' => 200,
        ]);
        $epsFile = $this->createStoredFile($tenantA, [
            'folder_id' => $folderA->id,
            'name' => 'Laudo EPS.pdf',
            'size_bytes' => 300,
        ]);
        $reportFile = $this->createStoredFile($tenantA, [
            'folder_id' => $folderB->id,
            'name' => 'Relatório.pdf',
            'size_bytes' => 400,
        ]);
        $otherFile = $this->createStoredFile($tenantB, [
            'folder_id' => $folderOther->id,
            'name' => 'Laudo raiz.pdf',
            'size_bytes' => 500,
        ]);

        $this->asToken($tokenA)->getJson("/api/files?folder_id={$folderA->id}&sort=name&direction=asc")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $certFile->id)
            ->assertJsonPath('data.1.id', $epsFile->id);

        $this->asToken($tokenA)->getJson('/api/files?folder_id=root&sort=name&direction=asc')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rootFile->id);

        $this->asToken($tokenA)->getJson('/api/files?search=laudo&sort=name&direction=asc')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $epsFile->id)
            ->assertJsonPath('data.1.id', $rootFile->id);

        $page1 = $this->asToken($tokenA)->getJson('/api/files?page=1&pageSize=2&sort=name&direction=asc');
        $page1->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.id', $certFile->id)
            ->assertJsonPath('data.1.id', $epsFile->id)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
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
                'meta' => ['page', 'pageSize', 'total'],
            ]);
        $this->assertArrayNotHasKey('storage_key', $page1->json('data.0'));

        $page2 = $this->asToken($tokenA)->getJson('/api/files?page=2&pageSize=2&sort=name&direction=asc');
        $page2->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('data.0.id', $rootFile->id)
            ->assertJsonPath('data.1.id', $reportFile->id);

        $this->asToken($tokenA)->getJson('/api/files?sort=size_bytes&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reportFile->id);

        $this->asToken($tokenA)->getJson('/api/files?folder_id=invalid-uuid')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);

        $this->asToken($tokenA)->getJson('/api/files?mime_type=image/png')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $rootFile->delete();

        $this->asToken($tokenA)->getJson('/api/files')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($tokenB)->getJson('/api/files')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $otherFile->id);

        $this->assertSame(4, StoredFile::withoutGlobalScopes()->whereNull('deleted_at')->count());
    }

    public function test_update_renames_moves_file_and_audits_changes_with_tenant_folder_validation(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $user = User::factory()->for($tenantA)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('files-update')->plainTextToken;

        $folderA = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Origem']);
        $folderB = Folder::create(['tenant_id' => $tenantA->id, 'name' => 'Destino']);
        $foreignFolder = Folder::create(['tenant_id' => $tenantB->id, 'name' => 'Externa']);
        $file = $this->createStoredFile($tenantA, [
            'folder_id' => $folderA->id,
            'name' => 'nome-antigo.pdf',
        ]);
        $foreignFile = $this->createStoredFile($tenantB, ['name' => 'externo.pdf']);

        $response = $this->asToken($token)->patchJson("/api/files/{$file->id}", [
            'name' => 'nome-novo.pdf',
            'folder_id' => $folderB->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $file->id)
            ->assertJsonPath('data.name', 'nome-novo.pdf')
            ->assertJsonPath('data.folder_id', $folderB->id);

        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'name' => 'nome-novo.pdf',
            'folder_id' => $folderB->id,
        ]);

        $audits = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('entity_id', $file->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(1, $audits);
        $this->assertSame($user->id, $audits[0]->user_id);
        $this->assertSame('update', $audits[0]->action->value);
        $this->assertSame([
            'before' => [
                'folder_id' => $folderA->id,
                'name' => 'nome-antigo.pdf',
            ],
            'after' => [
                'folder_id' => $folderB->id,
                'name' => 'nome-novo.pdf',
            ],
        ], $audits[0]->diff);

        $this->asToken($token)->patchJson("/api/files/{$file->id}", ['folder_id' => null])
            ->assertOk()
            ->assertJsonPath('data.folder_id', null);

        $secondAudit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('entity_id', $file->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame([
            'before' => ['folder_id' => $folderB->id],
            'after' => ['folder_id' => null],
        ], $secondAudit->diff);

        $foreignFolderResponse = $this->asToken($token)->patchJson("/api/files/{$file->id}", [
            'folder_id' => $foreignFolder->id,
        ]);
        $foreignFolderResponse->assertUnprocessable();
        $this->assertArrayHasKey('folder_id', $foreignFolderResponse->json('error.details'));

        $invalidFolderResponse = $this->asToken($token)->patchJson("/api/files/{$file->id}", [
            'folder_id' => (string) Str::uuid(),
        ]);
        $invalidFolderResponse->assertUnprocessable();
        $this->assertArrayHasKey('folder_id', $invalidFolderResponse->json('error.details'));

        $emptyName = $this->asToken($token)->patchJson("/api/files/{$file->id}", ['name' => '']);
        $emptyName->assertUnprocessable();
        $this->assertArrayHasKey('name', $emptyName->json('error.details'));

        $this->asToken($token)->patchJson("/api/files/{$foreignFile->id}", ['name' => 'Invasão'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertDatabaseHas('files', [
            'id' => $foreignFile->id,
            'name' => 'externo.pdf',
        ]);
    }

    public function test_view_url_returns_a_15_minute_signed_url_only_for_tenant_active_files(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:00'));

        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $file = $this->createStoredFile($tenantA, ['name' => 'laudo.pdf']);
        $foreignFile = $this->createStoredFile($tenantB, ['name' => 'externo.pdf']);

        $response = $this->asToken($tokenA)->getJson("/api/files/{$file->id}/url");

        $response->assertOk()
            ->assertJsonPath('data.expires_in', 900)
            ->assertJsonPath('data.expires_at', '2026-12-22T12:15:00Z')
            ->assertJsonPath('data.file.id', $file->id)
            ->assertJsonPath('data.file.name', 'laudo.pdf')
            ->assertJsonPath('data.file.tenant_id', $tenantA->id)
            ->assertJsonStructure([
                'data' => [
                    'url',
                    'expires_in',
                    'expires_at',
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
            ]);
        $this->assertStringContainsString($file->storage_key, $response->json('data.url'));
        $this->assertArrayNotHasKey('storage_key', $response->json('data.file'));

        Carbon::setTestNow(Carbon::parse('2026-12-22 12:10:00'));
        $later = $this->asToken($tokenA)->getJson("/api/files/{$file->id}/url");
        $later->assertOk()
            ->assertJsonPath('data.expires_at', '2026-12-22T12:25:00Z');

        $this->asToken($tokenA)->getJson("/api/files/{$foreignFile->id}/url")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenB)->getJson("/api/files/{$file->id}/url")
            ->assertNotFound();

        $file->delete();

        $this->asToken($tokenA)->getJson("/api/files/{$file->id}/url")
            ->assertNotFound();
    }

    public function test_destroy_soft_deletes_file_decrements_quota_and_blocks_active_links(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 5000,
            'storage_used_bytes' => 0,
        ]);
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('files-delete')->plainTextToken;
        $content = 'arquivo-1234';
        $uploaded = $this->uploadAndConfirm($tenant, $token, [
            'name' => 'laudo.pdf',
            'content' => $content,
        ]);

        $fileId = $uploaded['file']['id'];
        $storageKey = $uploaded['upload']['storage_key'];
        $company = Company::factory()->create(['tenant_id' => $tenant->id]);

        $linkResponse = $this->asToken($token)->postJson('/api/file-links', [
            'file_id' => $fileId,
            'entity_type' => 'companies',
            'entity_id' => $company->id,
        ]);
        $linkResponse->assertCreated();
        $linkId = $linkResponse->json('data.id');

        $blocked = $this->asToken($token)->deleteJson("/api/files/{$fileId}");
        $blocked->assertStatus(409)
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.details.dependents.file_links', 1)
            ->assertJsonPath('error.details.links.0.id', $linkId)
            ->assertJsonPath('error.details.links.0.entity_type', 'companies')
            ->assertJsonPath('error.details.links.0.module_label', 'Empresas')
            ->assertJsonPath('error.details.links.0.entity_id', $company->id)
            ->assertJsonPath('error.details.links.0.entity_label', $company->name);

        $this->assertDatabaseHas('files', ['id' => $fileId, 'deleted_at' => null]);
        $this->assertTrue(Storage::disk('supabase')->exists($storageKey));
        $this->assertSame(strlen($content), $tenant->refresh()->storage_used_bytes);

        $this->asToken($token)->deleteJson("/api/file-links/{$linkId}")->assertOk();

        $this->asToken($token)->deleteJson("/api/files/{$fileId}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('files', ['id' => $fileId]);
        $this->assertDatabaseCount('files', 1);
        $this->assertSame(0, $tenant->refresh()->storage_used_bytes);
        $this->assertFalse(Storage::disk('supabase')->exists($storageKey));

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('entity_id', $fileId)
            ->where('action', 'delete')
            ->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'folder_id' => null,
                'mime_type' => StorageKey::MIME_PDF,
                'name' => 'laudo.pdf',
                'size_bytes' => strlen($content),
                'storage_key' => $storageKey,
                'uploaded_by' => $user->id,
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->deleteJson("/api/files/{$fileId}")->assertNotFound();
        $this->asToken($token)->getJson('/api/files')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->assertSame(0, FileLink::withoutGlobalScopes()->count());
    }

    public function test_confirm_enforces_basic_quota_and_rolls_back_on_conflict(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 100,
            'storage_used_bytes' => 40,
        ]);
        $token = $this->tokenFor($tenant);

        // A própria emissão da URL assinada já é bloqueada quando excede a cota.
        $blockedUploadUrl = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'grande.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 70,
        ]);
        $blockedUploadUrl->assertStatus(413)
            ->assertJsonPath('error.code', 'STORAGE_QUOTA_EXCEEDED')
            ->assertJsonPath('error.details.used_bytes', 40)
            ->assertJsonPath('error.details.requested_bytes', 70)
            ->assertJsonPath('error.details.limit_bytes', 100)
            ->assertJsonPath('error.details.available_bytes', 60);

        // A confirmação revalida a cota sob lock: simula consumo concorrente
        // entre a emissão da URL e a confirmação do upload.
        $tenant->update(['storage_used_bytes' => 0]);

        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'grande.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 70,
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');
        Storage::disk('supabase')->put($upload['storage_key'], str_repeat('x', 70));
        $tenant->update(['storage_used_bytes' => 40]);

        $response = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'grande.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 70,
        ]);

        $response->assertStatus(413)
            ->assertJsonPath('error.code', 'STORAGE_QUOTA_EXCEEDED')
            ->assertJsonPath('error.details.used_bytes', 40)
            ->assertJsonPath('error.details.requested_bytes', 70)
            ->assertJsonPath('error.details.limit_bytes', 100)
            ->assertJsonPath('error.details.available_bytes', 60);

        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseCount('audit_log', 0);
        $this->assertSame(40, $tenant->refresh()->storage_used_bytes);

        $uploaded = $this->uploadAndConfirm($tenant, $token, [
            'name' => 'no-limite.pdf',
            'content' => str_repeat('y', 60),
        ]);

        $this->assertSame($uploaded['file']['id'], StoredFile::withoutGlobalScopes()->sole()->id);
        $this->assertSame(100, $tenant->refresh()->storage_used_bytes);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_viewer_is_read_only_and_write_roles_can_manage_files(): void
    {
        $tenant = Tenant::factory()->create();
        $file = $this->createStoredFile($tenant, ['name' => 'base.pdf']);
        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('files-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/files')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/files/{$file->id}/url")
            ->assertOk();

        $this->asToken($viewerToken)->postJson('/api/files/upload-url', [
            'name' => 'sem-permissao.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 10,
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
        $this->asToken($viewerToken)->postJson('/api/files', [])->assertForbidden();
        $this->asToken($viewerToken)->patchJson("/api/files/{$file->id}", ['name' => 'Sem permissão'])
            ->assertForbidden();
        $this->asToken($viewerToken)->deleteJson("/api/files/{$file->id}")
            ->assertForbidden();

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $token = $this->tokenFor($tenant, $role);

            $uploaded = $this->uploadAndConfirm($tenant, $token, [
                'name' => 'arquivo-'.$role->value.'.pdf',
                'content' => 'conteudo-'.$role->value,
            ]);

            $this->assertSame($tenant->id, $uploaded['file']['tenant_id']);
        }

        $this->assertDatabaseCount('files', 4);
        $this->assertSame(3, AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('action', 'create')
            ->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{upload: array<string, mixed>, file: array<string, mixed>, response: TestResponse}
     */
    private function uploadAndConfirm(Tenant $tenant, string $token, array $overrides = []): array
    {
        $content = (string) ($overrides['content'] ?? 'conteudo-pdf');
        $size = strlen($content);
        $name = (string) ($overrides['name'] ?? 'certificado.pdf');
        $mimeType = (string) ($overrides['mime_type'] ?? StorageKey::MIME_PDF);

        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => $name,
            'mime_type' => $mimeType,
            'size_bytes' => $size,
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');

        Storage::disk('supabase')->put($upload['storage_key'], $content);

        $payload = [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => $name,
            'mime_type' => $mimeType,
            'size_bytes' => $size,
        ];

        if (array_key_exists('folder_id', $overrides)) {
            $payload['folder_id'] = $overrides['folder_id'];
        }

        $confirm = $this->asToken($token)->postJson('/api/files', $payload);
        $confirm->assertCreated();

        return [
            'upload' => $upload,
            'file' => $confirm->json('data'),
            'response' => $confirm,
        ];
    }
}
