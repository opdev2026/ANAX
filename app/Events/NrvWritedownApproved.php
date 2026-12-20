<?php

namespace App\Events;

use App\Models\NrvWritedown;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An NRV write-down was approved and the lot's carrying cost was lowered. Phase 13 posts the journal from this event:
 * Dr Inventory write-down expense, Cr Inventory valuation allowance (or inventory, per the CPA), then sets
 * nrv_writedowns.journal_entry_id and state Posted.
 */
class NrvWritedownApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public NrvWritedown $writedown,
        public User $approver,
    ) {}
}
