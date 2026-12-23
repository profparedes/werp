<?php

declare(strict_types=1);

namespace App\Support\Files;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Regras de chave e validação de arquivos da Central de Arquivos.
 *
 * Chave padrão: `tenants/{tenant_id}/{uuid}.{ext}` (bucket privado; o acesso
 * ocorre somente por URLs assinadas geradas pela API).
 */
final class StorageKey
{
    public const MIME_PDF = 'application/pdf';

    public const MIME_PNG = 'image/png';

    public const MIME_JPEG = 'image/jpeg';

    /**
     * MIME permitido => extensões aceitas (a primeira é a canônica gerada).
     *
     * @var array<string, list<string>>
     */
    private const MIME_EXTENSIONS = [
        self::MIME_PDF => ['pdf'],
        self::MIME_PNG => ['png'],
        self::MIME_JPEG => ['jpg', 'jpeg'],
    ];

    private const UUID_PATTERN = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

    private const KEY_PATTERN = '/^tenants\/(?<tenant>'.self::UUID_PATTERN.')\/(?<file>'.self::UUID_PATTERN.')\.(?<extension>pdf|png|jpe?g)$/iD';

    /**
     * @return list<string>
     */
    public static function allowedMimeTypes(): array
    {
        return array_keys(self::MIME_EXTENSIONS);
    }

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return ['pdf', 'png', 'jpg', 'jpeg'];
    }

    public static function isAllowedMimeType(string $mimeType): bool
    {
        return isset(self::MIME_EXTENSIONS[self::parseMimeType($mimeType)]);
    }

    /**
     * Normaliza (minúsculas, sem parâmetros) e valida o MIME contra a allowlist.
     */
    public static function normalizeMimeType(string $mimeType): string
    {
        $normalized = self::parseMimeType($mimeType);

        if (! isset(self::MIME_EXTENSIONS[$normalized])) {
            throw new InvalidArgumentException(sprintf(
                'Tipo MIME não permitido: %s. Permitidos: %s.',
                $mimeType,
                implode(', ', self::allowedMimeTypes()),
            ));
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    public static function extensionsForMimeType(string $mimeType): array
    {
        return self::MIME_EXTENSIONS[self::normalizeMimeType($mimeType)];
    }

    /**
     * Extensão canônica usada na geração de chaves (image/jpeg => jpg).
     */
    public static function extensionForMimeType(string $mimeType): string
    {
        return self::extensionsForMimeType($mimeType)[0];
    }

    public static function normalizeExtension(string $extension): string
    {
        $normalized = strtolower(ltrim(trim($extension), '.'));

        if (! in_array($normalized, self::allowedExtensions(), true)) {
            throw new InvalidArgumentException(sprintf(
                'Extensão não permitida: %s. Permitidas: %s.',
                $extension,
                implode(', ', self::allowedExtensions()),
            ));
        }

        return $normalized;
    }

    public static function mimeTypeForExtension(string $extension): string
    {
        return match (self::normalizeExtension($extension)) {
            'pdf' => self::MIME_PDF,
            'png' => self::MIME_PNG,
            'jpg', 'jpeg' => self::MIME_JPEG,
        };
    }

    /**
     * Valida a extensão contra o MIME e retorna a extensão normalizada.
     */
    public static function assertAllowedExtensionForMimeType(string $extension, string $mimeType): string
    {
        $normalizedExtension = self::normalizeExtension($extension);
        $normalizedMimeType = self::normalizeMimeType($mimeType);

        if (! in_array($normalizedExtension, self::MIME_EXTENSIONS[$normalizedMimeType], true)) {
            throw new InvalidArgumentException(sprintf(
                'Extensão .%s incompatível com o tipo MIME %s.',
                $normalizedExtension,
                $normalizedMimeType,
            ));
        }

        return $normalizedExtension;
    }

    /**
     * Gera `tenants/{tenant_id}/{uuid}.{ext}` com UUID novo e extensão validada.
     */
    public static function generate(string $tenantId, string $mimeType, ?string $extension = null): string
    {
        return self::generateWithId($tenantId, strtolower((string) Str::uuid()), $mimeType, $extension);
    }

    /**
     * Gera `tenants/{tenant_id}/{file_id}.{ext}` reutilizando um UUID já
     * conhecido (ex.: `file_id` emitido em `POST /api/files/upload-url`).
     */
    public static function generateWithId(
        string $tenantId,
        string $fileId,
        string $mimeType,
        ?string $extension = null,
    ): string {
        $tenantId = trim($tenantId);
        $fileId = strtolower(trim($fileId));

        if (! Str::isUuid($tenantId)) {
            throw new InvalidArgumentException('O id do tenant deve ser um UUID válido.');
        }

        if (! Str::isUuid($fileId)) {
            throw new InvalidArgumentException('O id do arquivo deve ser um UUID válido.');
        }

        $mimeType = self::normalizeMimeType($mimeType);
        $extension = $extension !== null
            ? self::assertAllowedExtensionForMimeType($extension, $mimeType)
            : self::extensionForMimeType($mimeType);

        return sprintf('tenants/%s/%s.%s', $tenantId, $fileId, $extension);
    }

    public static function isValidKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    public static function assertValidKey(string $key): void
    {
        if (! self::isValidKey($key)) {
            throw new InvalidArgumentException(
                'storage_key inválido: use tenants/{tenant_id}/{uuid}.{ext} com extensão permitida (pdf, png, jpg ou jpeg).'
            );
        }
    }

    public static function tenantIdFromKey(string $key): string
    {
        return self::matchKey($key)['tenant'];
    }

    public static function fileIdFromKey(string $key): string
    {
        return strtolower(self::matchKey($key)['file']);
    }

    public static function extensionFromKey(string $key): string
    {
        return strtolower(self::matchKey($key)['extension']);
    }

    public static function mimeTypeFromKey(string $key): string
    {
        return self::mimeTypeForExtension(self::extensionFromKey($key));
    }

    private static function parseMimeType(string $mimeType): string
    {
        return strtolower(trim(explode(';', $mimeType, 2)[0]));
    }

    /**
     * @return array{tenant: string, file: string, extension: string}
     */
    private static function matchKey(string $key): array
    {
        self::assertValidKey($key);

        preg_match(self::KEY_PATTERN, $key, $matches);

        return [
            'tenant' => $matches['tenant'],
            'file' => $matches['file'],
            'extension' => $matches['extension'],
        ];
    }
}
