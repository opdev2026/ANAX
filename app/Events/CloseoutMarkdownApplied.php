<?php

namespace App\Events;

use App\Models\Lot;
use App\Models\LotMarkdown;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A closeout price was applied to a lot (a markdown rule with move_to_closeout, or a manager's closeout decision).
 */
class CloseoutMarkdownApplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Lot $lot,
        public LotMarkdown $markdown,
    ) {}
}
