<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Files\StorageKey;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;

class FileQuotaTest extends TestCase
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

    public function test_upload_url_allows_exact_limit_and_blocks_when_quota_is_reached(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 100,
            'storage_used_bytes' => 40,
        ]);
        $token = $this->tokenFor($tenant);

        $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'no-limite.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 60,
        ])->assertOk()
            ->assertJsonPath('data.size_bytes', 60)
            ->assertJsonPath('data.max_size_bytes', 60);

        $tenant->update(['storage_used_bytes' => 100]);

        $blocked = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'excedente.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => 1,
        ]);

        $blocked->assertStatus(413)
            ->assertJsonPath('error.code', 'STORAGE_QUOTA_EXCEEDED')
            ->assertJsonPath('error.message', 'Cota de armazenamento do tenant excedida.')
            ->assertJsonPath('error.details.used_bytes', 100)
            ->assertJsonPath('error.details.requested_bytes', 1)
            ->assertJsonPath('error.details.limit_bytes', 100)
            ->assertJsonPath('error.details.available_bytes', 0);

        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_auth_me_exposes_storage_quota_and_reflects_upload_and_delete(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 100,
        ]);
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('quota-me')->plainTextToken;
        $content = 'conteudo-quota';

        $this->asToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.tenant.storage_limit_bytes', 1000)
            ->assertJsonPath('data.tenant.storage_used_bytes', 100);

        $uploaded = $this->uploadAndConfirm($tenant, $token, $content);
        $fileId = $uploaded['file']['id'];

        $this->asToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.tenant.storage_used_bytes', 100 + strlen($content));

        $this->asToken($token)->deleteJson("/api/files/{$fileId}")->assertOk();

        $this->asToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.tenant.storage_used_bytes', 100);
    }

    public function test_destroy_never_debits_storage_used_bytes_below_zero(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 5,
        ]);
        $token = $this->tokenFor($tenant);
        $file = $this->createStoredFile($tenant, [
            'name' => 'legado.pdf',
            'size_bytes' => 50,
        ]);
        Storage::disk('supabase')->put($file->storage_key, str_repeat('x', 50));

        $this->asToken($token)->deleteJson("/api/files/{$file->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('files', ['id' => $file->id]);
        $this->assertSame(0, $tenant->refresh()->storage_used_bytes);
        $this->assertFalse(Storage::disk('supabase')->exists($file->storage_key));

        // Repetir a exclusão não debita a cota novamente nem toca no Storage.
        $this->asToken($token)->deleteJson("/api/files/{$file->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->assertSame(0, $tenant->refresh()->storage_used_bytes);
    }

    public function test_destroy_logs_storage_failure_and_keeps_database_consistent(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 20,
        ]);
        $token = $this->tokenFor($tenant);
        $file = $this->createStoredFile($tenant, [
            'name' => 'orfao.pdf',
            'size_bytes' => 20,
        ]);
        Storage::disk('supabase')->put($file->storage_key, str_repeat('x', 20));

        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')
            ->once()
            ->with($file->storage_key)
            ->andThrow(new RuntimeException('bucket offline'));
        Storage::shouldReceive('disk')->once()->with('supabase')->andReturn($disk);
        Log::spy();

        $this->asToken($token)->deleteJson("/api/files/{$file->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('files', ['id' => $file->id]);
        $this->assertSame(0, $tenant->refresh()->storage_used_bytes);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'files')
            ->where('entity_id', $file->id)
            ->where('action', 'delete')
            ->count());

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($file, $tenant): bool {
                return str_contains($message, 'Storage')
                    && ($context['file_id'] ?? null) === $file->id
                    && ($context['tenant_id'] ?? null) === $tenant->id
                    && ($context['storage_key'] ?? null) === $file->storage_key
                    && str_contains((string) ($context['reason'] ?? ''), 'bucket offline');
            });
    }

    public function test_storage_used_bytes_rolls_back_when_upload_confirmation_fails(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 40,
        ]);
        $token = $this->tokenFor($tenant);
        $content = 'abc';

        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'rollback.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');
        Storage::disk('supabase')->put($upload['storage_key'], $content);

        $this->failAuditInserts();

        $response = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'rollback.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseCount('audit_log', 0);
        $this->assertSame(40, $tenant->refresh()->storage_used_bytes);
    }

    public function test_storage_used_bytes_and_file_roll_back_when_delete_fails(): void
    {
        $tenant = Tenant::factory()->create([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 50,
        ]);
        $token = $this->tokenFor($tenant);
        $file = $this->createStoredFile($tenant, [
            'name' => 'nao-excluir.pdf',
            'size_bytes' => 50,
        ]);
        Storage::disk('supabase')->put($file->storage_key, str_repeat('x', 50));

        $this->failAuditInserts();

        $response = $this->asToken($token)->deleteJson("/api/files/{$file->id}");

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertDatabaseHas('files', [
            'id' => $file->id,
            'deleted_at' => null,
        ]);
        $this->assertSame(50, $tenant->refresh()->storage_used_bytes);
        $this->assertSame(0, AuditLog::withoutGlobalScope('tenant')->count());
        $this->assertTrue(Storage::disk('supabase')->exists($file->storage_key));
    }

    private function failAuditInserts(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Trigger de falha de auditoria implementado para SQLite nos testes.');
        }

        DB::unprepared(
            "CREATE TRIGGER fail_audit_insert BEFORE INSERT ON audit_log
             BEGIN SELECT RAISE(ABORT, 'audit failure'); END;"
        );
    }

    /**
     * @return array{upload: array<string, mixed>, file: array<string, mixed>}
     */
    private function uploadAndConfirm(Tenant $tenant, string $token, string $content): array
    {
        $uploadResponse = $this->asToken($token)->postJson('/api/files/upload-url', [
            'name' => 'quota.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $uploadResponse->assertOk();
        $upload = $uploadResponse->json('data');

        Storage::disk('supabase')->put($upload['storage_key'], $content);

        $confirm = $this->asToken($token)->postJson('/api/files', [
            'file_id' => $upload['file_id'],
            'storage_key' => $upload['storage_key'],
            'name' => 'quota.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($content),
        ]);
        $confirm->assertCreated();

        return [
            'upload' => $upload,
            'file' => $confirm->json('data'),
        ];
    }
}
