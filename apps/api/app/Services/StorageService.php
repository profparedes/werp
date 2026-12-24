<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Files\StorageKey;
use Aws\Exception\AwsException;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Camada de Object Storage (Supabase Storage S3-compatible) da Central de
 * Arquivos. Gera URLs assinadas de upload/download, remove objetos e consulta
 * metadados sem expor credenciais ao front-end.
 */
final class StorageService
{
    public const DEFAULT_URL_TTL_SECONDS = 900;

    public const MAX_URL_TTL_SECONDS = 604800;

    public const UPLOAD_METHOD = 'PUT';

    public function __construct(
        private readonly ?string $diskName = null,
        private readonly ?int $defaultTtlSeconds = null,
    ) {}

    public function diskName(): string
    {
        $name = $this->diskName ?? (string) config('storage.disk', 'supabase');

        if (trim($name) === '') {
            throw new InvalidArgumentException('Disk de Object Storage não configurado (FILE_STORAGE_DISK).');
        }

        return $name;
    }

    /**
     * Gera URL assinada de upload direto (`PUT`) com expiração configurável.
     *
     * O `max_size_bytes` retornado é o limite efetivo autorizado pela API
     * (configurável por `FILE_STORAGE_MAX_UPLOAD_BYTES`); a confirmação de
     * metadados/tamanho e a cota continuam sendo validadas na API (WERP-029/033).
     *
     * @return array{
     *     key: string,
     *     url: string,
     *     method: string,
     *     headers: array<string, string>,
     *     expires_in: int,
     *     expires_at: string,
     *     mime_type: string,
     *     max_size_bytes: int
     * }
     */
    public function createUploadUrl(
        string $key,
        string $mimeType,
        ?int $maxSizeBytes = null,
        ?int $expiresInSeconds = null,
    ): array {
        StorageKey::assertValidKey($key);
        $mimeType = StorageKey::normalizeMimeType($mimeType);
        $expiresIn = $this->resolveExpiresIn($expiresInSeconds);

        $limit = $this->maxUploadBytes();

        if ($maxSizeBytes !== null && ($maxSizeBytes < 1 || $maxSizeBytes > $limit)) {
            throw new InvalidArgumentException(sprintf(
                'max_size_bytes deve estar entre 1 e %d bytes.',
                $limit,
            ));
        }

        $effectiveMaxSize = $maxSizeBytes ?? $limit;
        $expiration = $this->expiration($expiresIn);

        $temporaryUpload = $this->disk()->temporaryUploadUrl(
            $key,
            $expiration,
            ['ContentType' => $mimeType],
        );

        $url = is_array($temporaryUpload) ? (string) ($temporaryUpload['url'] ?? '') : (string) $temporaryUpload;
        $headers = $this->sanitizeHeaders(is_array($temporaryUpload) ? ($temporaryUpload['headers'] ?? []) : []);

        if (! $this->hasHeader($headers, 'Content-Type')) {
            $headers['Content-Type'] = $mimeType;
        }

        return [
            'key' => $key,
            'url' => $url,
            'method' => self::UPLOAD_METHOD,
            'headers' => $headers,
            'expires_in' => $expiresIn,
            'expires_at' => $expiration->toIso8601ZuluString(),
            'mime_type' => $mimeType,
            'max_size_bytes' => $effectiveMaxSize,
        ];
    }

    /**
     * Gera URL assinada temporária de download/visualização (GET).
     *
     * @return array{key: string, url: string, expires_in: int, expires_at: string}
     */
    public function createDownloadUrl(string $key, ?int $expiresInSeconds = null): array
    {
        StorageKey::assertValidKey($key);
        $expiresIn = $this->resolveExpiresIn($expiresInSeconds);
        $expiration = $this->expiration($expiresIn);

        return [
            'key' => $key,
            'url' => (string) $this->disk()->temporaryUrl($key, $expiration),
            'expires_in' => $expiresIn,
            'expires_at' => $expiration->toIso8601ZuluString(),
        ];
    }

    /**
     * Lê o conteúdo binário de um objeto do bucket (usado na geração do Data
     * Book, WERP-035). Retorna null quando o objeto não existe.
     */
    public function readObject(string $key): ?string
    {
        StorageKey::assertValidKey($key);
        $disk = $this->disk();

        if (! $disk->exists($key)) {
            return null;
        }

        $contents = $disk->get($key);

        return is_string($contents) ? $contents : null;
    }

    /**
     * Remove um objeto do bucket. Retorna o resultado do disk (true em sucesso).
     */
    public function deleteObject(string $key): bool
    {
        StorageKey::assertValidKey($key);

        return (bool) $this->disk()->delete($key);
    }

    /**
     * Retorna metadados do objeto (`headObject` no S3) ou null quando não existe.
     *
     * @return array{
     *     key: string,
     *     size_bytes: int,
     *     mime_type: string|null,
     *     last_modified: string|null,
     *     etag: string|null
     * }|null
     */
    public function headObject(string $key): ?array
    {
        StorageKey::assertValidKey($key);
        $disk = $this->disk();

        if ($disk instanceof AwsS3V3Adapter) {
            return $this->headObjectFromS3($disk, $key);
        }

        if (! $disk->exists($key)) {
            return null;
        }

        return [
            'key' => $key,
            'size_bytes' => (int) $disk->size($key),
            'mime_type' => $disk->mimeType($key),
            'last_modified' => Carbon::createFromTimestamp($disk->lastModified($key))->utc()->toIso8601ZuluString(),
            'etag' => null,
        ];
    }

    public function maxUploadBytes(): int
    {
        $limit = (int) config('storage.max_upload_bytes', 20971520);

        if ($limit < 1) {
            throw new InvalidArgumentException('FILE_STORAGE_MAX_UPLOAD_BYTES deve ser maior que zero.');
        }

        return $limit;
    }

    /**
     * @return array{
     *     key: string,
     *     size_bytes: int,
     *     mime_type: string|null,
     *     last_modified: string|null,
     *     etag: string|null
     * }|null
     */
    private function headObjectFromS3(AwsS3V3Adapter $disk, string $key): ?array
    {
        $bucket = (string) config('filesystems.disks.'.$this->diskName().'.bucket', '');

        if ($bucket === '') {
            throw new InvalidArgumentException('Bucket do Object Storage não configurado.');
        }

        try {
            $result = $disk->getClient()->headObject([
                'Bucket' => $bucket,
                'Key' => $key,
            ]);
        } catch (AwsException $exception) {
            if ($exception->getStatusCode() === 404
                || in_array($exception->getAwsErrorCode(), ['NotFound', 'NoSuchKey'], true)) {
                return null;
            }

            throw $exception;
        }

        $lastModified = $result['LastModified'] ?? null;

        return [
            'key' => $key,
            'size_bytes' => (int) ($result['ContentLength'] ?? 0),
            'mime_type' => isset($result['ContentType']) ? (string) $result['ContentType'] : null,
            'last_modified' => $lastModified instanceof DateTimeInterface
                ? Carbon::instance($lastModified)->utc()->toIso8601ZuluString()
                : null,
            'etag' => isset($result['ETag']) ? trim((string) $result['ETag'], '"') : null,
        ];
    }

    private function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    private function resolveExpiresIn(?int $expiresInSeconds): int
    {
        $seconds = $expiresInSeconds
            ?? $this->defaultTtlSeconds
            ?? (int) config('storage.url_ttl_seconds', self::DEFAULT_URL_TTL_SECONDS);

        if ($seconds < 1 || $seconds > self::MAX_URL_TTL_SECONDS) {
            throw new InvalidArgumentException(sprintf(
                'A expiração da URL assinada deve estar entre 1 e %d segundos.',
                self::MAX_URL_TTL_SECONDS,
            ));
        }

        return $seconds;
    }

    private function expiration(int $expiresInSeconds): Carbon
    {
        return now()->addSeconds($expiresInSeconds);
    }

    /**
     * Remove headers controlados pelo navegador (ex.: Host) e normaliza valores.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, string>
     */
    private function sanitizeHeaders(array $headers): array
    {
        $sanitized = [];

        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'host') {
                continue;
            }

            $sanitized[(string) $name] = is_array($value)
                ? implode(', ', array_map(static fn (mixed $item): string => (string) $item, $value))
                : (string) $value;
        }

        return $sanitized;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function hasHeader(array $headers, string $name): bool
    {
        foreach (array_keys($headers) as $headerName) {
            if (strtolower($headerName) === strtolower($name)) {
                return true;
            }
        }

        return false;
    }
}
