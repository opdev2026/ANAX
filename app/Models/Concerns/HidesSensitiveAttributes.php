<?php

namespace App\Models\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Cost and margin attributes are left out of toArray() (API responses, exports) unless the viewer holds view_cost.
 */
trait HidesSensitiveAttributes
{
    /**
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return ['standard_cost_cents', 'average_cost_cents', 'last_cost_cents', 'min_margin_percent'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        if (Gate::allows('view_cost')) {
            return $attributes;
        }

        return Arr::except($attributes, $this->sensitiveAttributes());
    }
}
