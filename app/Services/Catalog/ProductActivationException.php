<?php

namespace App\Services\Catalog;

use RuntimeException;

class ProductActivationException extends RuntimeException
{
    /**
     * @param  list<string>  $missing
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('Product cannot be activated yet. Missing: '.implode(', ', $missing).'.');
    }
}
