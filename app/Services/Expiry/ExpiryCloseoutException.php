<?php

namespace App\Services\Expiry;

use RuntimeException;

/**
 * A closeout, markdown, write-down, recall or trace rule was broken.
 */
class ExpiryCloseoutException extends RuntimeException
{
    public static function noPriceBase(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} has no list price to mark down from. Set a retail price first.");
    }

    public static function invalidPrice(): self
    {
        return new self('Enter a markdown percent between 0 and 100, or a new price above zero.');
    }

    public static function notInCloseout(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} is not in Closeout.");
    }

    public static function reviewCompleted(): self
    {
        return new self('This closeout review is completed. Its lines can no longer be decided.');
    }

    public static function lineAlreadyDecided(): self
    {
        return new self('This line already has a decision.');
    }

    public static function actionNeedsLot(): self
    {
        return new self('This action needs a lot. Slow-moving product lines can only be kept, offered or marked down by product.');
    }

    public static function noChoiceMade(): self
    {
        return new self('Choose an action for this line before applying it.');
    }

    public static function kitRequired(): self
    {
        return new self('Choose the kit product the stock is bundled into.');
    }

    public static function noStockAt(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} has no available stock to move.");
    }

    public static function writeDownNotOpen(): self
    {
        return new self('Only a proposed write-down can be decided.');
    }

    public static function reasonRequired(): self
    {
        return new self('Write the reason for the recall.');
    }

    public static function recallNotOpen(): self
    {
        return new self('This recall is closed.');
    }

    public static function vendorRequired(): self
    {
        return new self('Choose the vendor before returning the recalled stock.');
    }

    public static function noLotsOnRecall(): self
    {
        return new self('Choose at least one lot for the recall.');
    }

    public static function lotIsNotOnRecall(): self
    {
        return new self('That customer is not on this recall.');
    }
}
