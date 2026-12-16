<?php

namespace App\Models\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Sensitive attributes are left out of toArray() (API responses, exports) unless the viewer holds the ability
 * returned by sensitiveAttributesAbility(). Products gate their costs with view_cost; vendors gate their private data.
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

    public function sensitiveAttributesAbility(): string
    {
        return 'view_cost';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        if (Gate::allows($this->sensitiveAttributesAbility())) {
            return $attributes;
        }

        return Arr::except($attributes, $this->sensitiveAttributes());
    }
}
