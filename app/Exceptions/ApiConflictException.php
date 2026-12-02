<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A state conflict (409) that carries the same per-line issue shape as the
 * cart quote, plus a machine-readable code.
 */
class ApiConflictException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $issues
     */
    public function __construct(
        public readonly array $issues,
        public readonly string $conflictCode,
        string $message = 'Some items in your cart are no longer available.',
    ) {
        parent::__construct($message);
    }
}
