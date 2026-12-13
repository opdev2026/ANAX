<?php

namespace App\Models\Concerns;

use App\Services\Numbering\DocumentNumberService;
use Illuminate\Database\Eloquent\Model;

/**
 * Models using this trait must declare `protected static string $documentType`.
 */
trait HasDocumentNumber
{
    protected static function bootHasDocumentNumber(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('number'))) {
                $model->setAttribute('number', app(DocumentNumberService::class)->next($model::$documentType));
            }
        });
    }
}
