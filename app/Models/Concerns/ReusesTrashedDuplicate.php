<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Soft-deleted rows keep their unique key, so re-adding a removed limit would violate the unique index.
 * Creating a duplicate of a trashed row restores that row with the new values instead.
 */
trait ReusesTrashedDuplicate
{
    /**
     * @return list<string>
     */
    abstract public function uniqueKeyColumns(): array;

    protected static function bootReusesTrashedDuplicate(): void
    {
        static::creating(function (Model $model): bool {
            $attributes = $model->getAttributes();

            $trashed = static::onlyTrashed()
                ->where(Arr::only($attributes, $model->uniqueKeyColumns()))
                ->first();

            if ($trashed === null) {
                return true;
            }

            $trashed->restore();
            $trashed->fill(Arr::except($attributes, [$model->getKeyName(), 'created_at']))->save();

            return false;
        });
    }
}
