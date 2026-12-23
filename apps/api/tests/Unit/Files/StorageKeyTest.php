<?php

declare(strict_types=1);

namespace Tests\Unit\Files;

use App\Support\Files\StorageKey;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class StorageKeyTest extends TestCase
{
    public function test_generates_standard_key_with_canonical_extension_for_tenant(): void
    {
        $tenantId = (string) Str::uuid();

        $pdfKey = StorageKey::generate($tenantId, StorageKey::MIME_PDF);
        $pngKey = StorageKey::generate($tenantId, StorageKey::MIME_PNG);
        $jpegKey = StorageKey::generate($tenantId, StorageKey::MIME_JPEG);

        foreach ([$pdfKey, $pngKey, $jpegKey] as $key) {
            $this->assertMatchesRegularExpression(
                '/^tenants\/'.preg_quote($tenantId, '/').'\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(pdf|png|jpg)$/',
                $key,
            );
            $this->assertTrue(StorageKey::isValidKey($key));
            $this->assertSame($tenantId, StorageKey::tenantIdFromKey($key));
        }

        $this->assertStringEndsWith('.pdf', $pdfKey);
        $this->assertStringEndsWith('.png', $pngKey);
        $this->assertStringEndsWith('.jpg', $jpegKey);
        $this->assertNotSame($pdfKey, StorageKey::generate($tenantId, StorageKey::MIME_PDF));
    }

    public function test_accepts_jpeg_extension_and_validates_extension_against_mime(): void
    {
        $tenantId = (string) Str::uuid();

        $key = StorageKey::generate($tenantId, StorageKey::MIME_JPEG, '.JPEG');

        $this->assertStringEndsWith('.jpeg', $key);
        $this->assertSame('jpeg', StorageKey::extensionFromKey($key));
        $this->assertSame(StorageKey::MIME_JPEG, StorageKey::mimeTypeFromKey($key));
        $this->assertSame('jpg', StorageKey::extensionForMimeType(StorageKey::MIME_JPEG));
        $this->assertSame(StorageKey::MIME_JPEG, StorageKey::mimeTypeForExtension('JPG'));

        $this->expectException(InvalidArgumentException::class);
        StorageKey::generate($tenantId, StorageKey::MIME_PDF, 'png');
    }

    public function test_rejects_unsupported_mime_types_and_invalid_tenant_ids(): void
    {
        $tenantId = (string) Str::uuid();

        foreach (['text/plain', 'image/gif', 'application/zip', '', 'image/svg+xml'] as $mime) {
            $this->assertFalse(StorageKey::isAllowedMimeType($mime));

            try {
                StorageKey::generate($tenantId, $mime);
                $this->fail("MIME {$mime} deveria ser rejeitado.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertTrue(StorageKey::isAllowedMimeType('IMAGE/JPEG'));
        $this->assertSame(StorageKey::MIME_JPEG, StorageKey::normalizeMimeType(' Image/JPEG ; charset=binary'));
        $this->assertSame(['pdf', 'png', 'jpg', 'jpeg'], StorageKey::allowedExtensions());
        $this->assertSame(['application/pdf', 'image/png', 'image/jpeg'], StorageKey::allowedMimeTypes());

        $this->expectException(InvalidArgumentException::class);
        StorageKey::generate('tenant-demo', StorageKey::MIME_PDF);
    }

    public function test_validates_standard_keys_and_rejects_arbitrary_paths(): void
    {
        $validKey = StorageKey::generate((string) Str::uuid(), StorageKey::MIME_PDF);
        StorageKey::assertValidKey($validKey);

        $invalidKeys = [
            '',
            'certificado.pdf',
            'tenants/not-a-uuid/'.Str::uuid().'.pdf',
            'tenants/'.Str::uuid().'/not-a-uuid.pdf',
            'tenants/'.Str::uuid().'/'.Str::uuid().'.exe',
            'tenants/'.Str::uuid().'/../'.Str::uuid().'.pdf',
            'prefix/tenants/'.Str::uuid().'/'.Str::uuid().'.pdf',
            $validKey."\n",
        ];

        foreach ($invalidKeys as $key) {
            $this->assertFalse(StorageKey::isValidKey($key), "Chave inválida aceita: {$key}");

            try {
                StorageKey::assertValidKey($key);
                $this->fail("Chave inválida deveria lançar exceção: {$key}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        StorageKey::tenantIdFromKey('invalid');
    }
}
