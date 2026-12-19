<?php

namespace App\Events;

use App\Models\Disposal;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after an approved disposal, sample, donation or internal-use issue posts. Phase 13 posts the journal to the
 * reason code's GL account (expired stock, samples, donations) against Inventory.
 */
class DisposalPosted
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{reason_code_id: int|null, gl_account_code: string|null, value_cents: int, qty: float}>  $postings
     */
    public function __construct(
        public Disposal $disposal,
        public array $postings,
    ) {}
}
