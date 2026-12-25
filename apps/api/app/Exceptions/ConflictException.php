<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Business/state conflict (e.g., deletion with active dependents).
 *
 * Rendered by ApiErrorRenderer as `409 CONFLICT` in the standard envelope.
 */
final class ConflictException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        string $message = 'Conflito com o estado atual do recurso.',
        private readonly ?array $details = null,
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function details(): ?array
    {
        return $this->details;
    }
}
