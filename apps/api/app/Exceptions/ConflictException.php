<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Conflito de negócio/estado (ex.: exclusão com dependentes ativos).
 *
 * Renderizado pelo ApiErrorRenderer como `409 CONFLICT` no envelope padrão.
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
