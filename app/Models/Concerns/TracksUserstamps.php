<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Fills created_by / updated_by from the authenticated user when the model lists them as fillable.
 */
trait TracksUserstamps
{
    protected static function bootTracksUserstamps(): void
    {
        static::creating(function (Model $model): void {
            if (auth()->check() && in_array('created_by', $model->getFillable(), true)) {
                $model->setAttribute('created_by', auth()->id());
            }
        });

        static::updating(function (Model $model): void {
            if (auth()->check() && in_array('updated_by', $model->getFillable(), true)) {
                $model->setAttribute('updated_by', auth()->id());
            }
        });
    }
}
