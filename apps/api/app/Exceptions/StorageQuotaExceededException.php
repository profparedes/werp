<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Tenant storage quota exceeded (HTTP 413).
 *
 * Rendered by ApiErrorRenderer as `413 STORAGE_QUOTA_EXCEEDED` in the
 * standard envelope, with details for the frontend to display used/requested/limit.
 */
final class StorageQuotaExceededException extends RuntimeException
{
    public const ERROR_CODE = 'STORAGE_QUOTA_EXCEEDED';

    public function __construct(
        private readonly int $usedBytes,
        private readonly int $requestedBytes,
        private readonly int $limitBytes,
        ?string $message = null,
    ) {
        parent::__construct($message ?? __('messages.errors.storage_quota'));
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
