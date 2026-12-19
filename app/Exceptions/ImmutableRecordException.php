<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when code tries to change or delete an append-only record (stock movements). Corrections are reversals.
 */
class ImmutableRecordException extends RuntimeException
{
    public static function forModel(string $modelName): self
    {
        return new self("{$modelName} records are immutable. Record a reversing entry instead of changing or deleting it.");
    }
}
