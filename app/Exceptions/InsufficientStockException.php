<?php

namespace App\Exceptions;

use App\Services\Inventory\InventoryException;

/**
 * A move or reservation would take a balance below zero, or below its reserved quantity.
 */
class InsufficientStockException extends InventoryException
{
    public static function forBalance(float $requested, float $available): self
    {
        return new self(sprintf(
            'Only %s units are available; %s were requested.',
            self::formatQuantity($available),
            self::formatQuantity($requested),
        ));
    }

    private static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 4, '.', ''), '0'), '.');
    }
}
