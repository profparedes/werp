<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\StorageService;
use App\Support\Files\StorageKey;
use Aws\Command;
use Aws\S3\Exception\S3Exception;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class StorageServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_supabase_disk_and_storage_defaults_are_configured(): void
    {
        $this->assertSame('s3', config('filesystems.disks.supabase.driver'));
        $this->assertTrue(config('filesystems.disks.supabase.use_path_style_endpoint'));
        $this->assertSame('private', config('filesystems.disks.supabase.visibility'));
        $this->assertTrue(config('filesystems.disks.supabase.throw'));

        $this->assertSame('supabase', config('storage.disk'));
        $this->assertSame(900, config('storage.url_ttl_seconds'));
        $this->assertSame(StorageService::DEFAULT_URL_TTL_SECONDS, (int) config('storage.url_ttl_seconds'));
        $this->assertGreaterThan(0, (int) config('storage.max_upload_bytes'));
    }

    public function test_create_upload_url_returns_presigned_put_with_headers_and_default_expiration(): void
    {
        $this->configureS3Disk();
        $service = app(StorageService::class);
        $tenantId = (string) Str::uuid();
        $key = StorageKey::generate($tenantId, StorageKey::MIME_PDF);
        $maxSize = 5 * 1024 * 1024;

        $result = $service->createUploadUrl($key, StorageKey::MIME_PDF, $maxSize);

        $this->assertSame($key, $result['key']);
        $this->assertSame(StorageService::UPLOAD_METHOD, $result['method']);
        $this->assertSame('PUT', $result['method']);
        $this->assertSame(900, $result['expires_in']);
        $this->assertSame($maxSize, $result['max_size_bytes']);
        $this->assertSame(StorageKey::MIME_PDF, $result['mime_type']);
        $this->assertSame(['Content-Type' => StorageKey::MIME_PDF], $result['headers']);
        $this->assertArrayNotHasKey('Host', $result['headers']);

        $expiresAt = Carbon::parse($result['expires_at']);
        $this->assertTrue($expiresAt->between(
            now()->addSeconds(895),
            now()->addSeconds(905),
        ));

        $parts = parse_url($result['url']);
        $this->assertSame('https', $parts['scheme']);
        $this->assertSame('demo.supabase.co', $parts['host']);
        $this->assertSame('/storage/v1/s3/werp-files/'.$key, $parts['path']);
        $this->assertStringNotContainsString('test-secret', $result['url']);

        parse_str($parts['query'] ?? '', $query);
        $this->assertSame('AWS4-HMAC-SHA256', $query['X-Amz-Algorithm']);
        $this->assertGreaterThanOrEqual(895, (int) $query['X-Amz-Expires']);
        $this->assertLessThanOrEqual(900, (int) $query['X-Amz-Expires']);
        $this->assertSame('host', $query['X-Amz-SignedHeaders']);
        $this->assertStringContainsString('test-key', $query['X-Amz-Credential']);
        $this->assertStringContainsString('us-east-1', $query['X-Amz-Credential']);
        $this->assertNotEmpty($query['X-Amz-Signature']);
    }

    public function test_create_upload_url_respects_custom_expiration_and_normalizes_mime(): void
    {
        $this->configureS3Disk();
        $service = app(StorageService::class);
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_JPEG, 'jpeg');

        $result = $service->createUploadUrl($key, ' IMAGE/JPEG ; charset=binary ', null, 60);

        $this->assertSame(60, $result['expires_in']);
        $this->assertSame('image/jpeg', $result['mime_type']);
        $this->assertSame(['Content-Type' => 'image/jpeg'], $result['headers']);
        $this->assertSame((int) config('storage.max_upload_bytes'), $result['max_size_bytes']);

        $parts = parse_url($result['url']);
        parse_str($parts['query'] ?? '', $query);
        $this->assertGreaterThanOrEqual(55, (int) $query['X-Amz-Expires']);
        $this->assertLessThanOrEqual(60, (int) $query['X-Amz-Expires']);
    }

    public function test_create_upload_url_validates_key_mime_max_size_and_expiration(): void
    {
        $this->configureS3Disk();
        $service = app(StorageService::class);
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PDF);

        $this->expectInvalidArgument(fn () => $service->createUploadUrl('certificado.pdf', 'application/pdf'));
        $this->expectInvalidArgument(fn () => $service->createUploadUrl($key, 'text/plain'));
        $this->expectInvalidArgument(fn () => $service->createUploadUrl($key, 'application/pdf', 0));
        $this->expectInvalidArgument(fn () => $service->createUploadUrl(
            $key,
            'application/pdf',
            (int) config('storage.max_upload_bytes') + 1,
        ));
        $this->expectInvalidArgument(fn () => $service->createUploadUrl($key, 'application/pdf', null, 0));
        $this->expectInvalidArgument(fn () => $service->createUploadUrl(
            $key,
            'application/pdf',
            null,
            StorageService::MAX_URL_TTL_SECONDS + 1,
        ));
    }

    public function test_create_download_url_returns_signed_get_with_default_and_custom_expiration(): void
    {
        $this->configureS3Disk();
        $service = app(StorageService::class);
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PNG);

        $default = $service->createDownloadUrl($key);

        $this->assertSame($key, $default['key']);
        $this->assertSame(900, $default['expires_in']);
        $this->assertTrue(Carbon::parse($default['expires_at'])->between(
            now()->addSeconds(895),
            now()->addSeconds(905),
        ));

        $parts = parse_url($default['url']);
        $this->assertSame('https', $parts['scheme']);
        $this->assertSame('/storage/v1/s3/werp-files/'.$key, $parts['path']);
        parse_str($parts['query'] ?? '', $query);
        $this->assertSame('AWS4-HMAC-SHA256', $query['X-Amz-Algorithm']);
        $this->assertGreaterThanOrEqual(895, (int) $query['X-Amz-Expires']);
        $this->assertLessThanOrEqual(900, (int) $query['X-Amz-Expires']);
        $this->assertNotEmpty($query['X-Amz-Signature']);
        $this->assertStringNotContainsString('test-secret', $default['url']);

        $custom = $service->createDownloadUrl($key, 120);
        $this->assertSame(120, $custom['expires_in']);
        $parts = parse_url($custom['url']);
        parse_str($parts['query'] ?? '', $query);
        $this->assertGreaterThanOrEqual(115, (int) $query['X-Amz-Expires']);
        $this->assertLessThanOrEqual(120, (int) $query['X-Amz-Expires']);

        $this->expectInvalidArgument(fn () => $service->createDownloadUrl($key, 0));
        $this->expectInvalidArgument(fn () => $service->createDownloadUrl(
            $key,
            StorageService::MAX_URL_TTL_SECONDS + 1,
        ));
        $this->expectInvalidArgument(fn () => $service->createDownloadUrl('invalid/key.pdf'));
    }

    public function test_delete_object_removes_file_and_validates_key(): void
    {
        Storage::fake('supabase');
        config()->set('storage.disk', 'supabase');

        $service = app(StorageService::class);
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PDF);

        Storage::disk('supabase')->put($key, 'conteudo');
        $this->assertTrue(Storage::disk('supabase')->exists($key));

        $this->assertTrue($service->deleteObject($key));
        $this->assertFalse(Storage::disk('supabase')->exists($key));
        $this->assertTrue($service->deleteObject($key));

        $this->expectInvalidArgument(fn () => $service->deleteObject('../fora.pdf'));
    }

    public function test_head_object_uses_local_fallback_and_returns_null_when_missing(): void
    {
        Storage::fake('supabase');
        config()->set('storage.disk', 'supabase');

        $service = app(StorageService::class);
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PDF);
        $missingKey = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PNG);

        Storage::disk('supabase')->put($key, 'pdf-content');

        $metadata = $service->headObject($key);

        $this->assertNotNull($metadata);
        $this->assertSame($key, $metadata['key']);
        $this->assertSame(11, $metadata['size_bytes']);
        $this->assertNotNull($metadata['mime_type']);
        $this->assertNotNull($metadata['last_modified']);
        $this->assertNull($metadata['etag']);

        $this->assertNull($service->headObject($missingKey));

        $this->expectInvalidArgument(fn () => $service->headObject('invalid'));
    }

    public function test_head_object_uses_s3_client_and_maps_not_found_to_null(): void
    {
        config()->set('storage.disk', 'supabase');
        config()->set('filesystems.disks.supabase.bucket', 'werp-files');
        $key = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PDF);

        $client = Mockery::mock();
        $client->shouldReceive('headObject')
            ->once()
            ->with(['Bucket' => 'werp-files', 'Key' => $key])
            ->andReturn([
                'ContentLength' => 2048,
                'ContentType' => StorageKey::MIME_PDF,
                'LastModified' => new DateTimeImmutable('2026-12-22T12:00:00Z'),
                'ETag' => '"abc123"',
            ]);

        $disk = Mockery::mock(AwsS3V3Adapter::class);
        $disk->shouldReceive('getClient')->once()->andReturn($client);

        Storage::shouldReceive('disk')->once()->with('supabase')->andReturn($disk);

        $metadata = app(StorageService::class)->headObject($key);

        $this->assertSame([
            'key' => $key,
            'size_bytes' => 2048,
            'mime_type' => StorageKey::MIME_PDF,
            'last_modified' => '2026-12-22T12:00:00Z',
            'etag' => 'abc123',
        ], $metadata);

        $missingClient = Mockery::mock();
        $missingClient->shouldReceive('headObject')
            ->once()
            ->andThrow(new S3Exception(
                'Not Found',
                new Command('HeadObject'),
                [
                    'response' => new Response(404),
                    'code' => 'NotFound',
                ],
            ));

        $missingDisk = Mockery::mock(AwsS3V3Adapter::class);
        $missingDisk->shouldReceive('getClient')->once()->andReturn($missingClient);

        Storage::shouldReceive('disk')->once()->with('supabase')->andReturn($missingDisk);

        $this->assertNull(app(StorageService::class)->headObject($key));
    }

    public function test_service_rejects_empty_disk_name_and_invalid_storage_limit(): void
    {
        $service = new StorageService('');

        $this->expectInvalidArgument(fn () => $service->diskName());

        config()->set('storage.max_upload_bytes', 0);
        $this->expectInvalidArgument(fn () => app(StorageService::class)->maxUploadBytes());
    }

    private function configureS3Disk(): void
    {
        config()->set('storage.disk', 'supabase');
        config()->set('storage.url_ttl_seconds', 900);
        config()->set('storage.max_upload_bytes', 20971520);
        config()->set('filesystems.disks.supabase', [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'werp-files',
            'endpoint' => 'https://demo.supabase.co/storage/v1/s3',
            'use_path_style_endpoint' => true,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ]);

        Storage::forgetDisk('supabase');
    }

    private function expectInvalidArgument(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Era esperada uma InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
