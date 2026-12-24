<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Cota de armazenamento do tenant excedida (HTTP 413).
 *
 * Renderizado pelo ApiErrorRenderer como `413 STORAGE_QUOTA_EXCEEDED` no
 * envelope padrão, com detalhes para o front exibir uso/solicitado/limite.
 */
final class StorageQuotaExceededException extends RuntimeException
{
    public const ERROR_CODE = 'STORAGE_QUOTA_EXCEEDED';

    public function __construct(
        private readonly int $usedBytes,
        private readonly int $requestedBytes,
        private readonly int $limitBytes,
        string $message = 'Cota de armazenamento do tenant excedida.',
    ) {
        parent::__construct($message);
    }

    /**
     * @return array{
     *     used_bytes: int,
     *     requested_bytes: int,
     *     limit_bytes: int,
     *     available_bytes: int
     * }
     */
    public function details(): array
    {
        return [
            'used_bytes' => $this->usedBytes,
            'requested_bytes' => $this->requestedBytes,
            'limit_bytes' => $this->limitBytes,
            'available_bytes' => max(0, $this->limitBytes - $this->usedBytes),
        ];
    }
}
