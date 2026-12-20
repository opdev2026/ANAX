<?php

namespace App\Jobs;

use App\Services\Closeout\NrvWritedownService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Nightly (02:00): proposes NRV write-downs for lots whose markdown or closeout price is below cost. Each proposal goes to
 * the approvals engine. Idempotent: a lot with an open proposal gets no second one.
 */
class ProposeNrvWritedowns implements ShouldQueue
{
    use Queueable;

    public function handle(NrvWritedownService $writedowns): void
    {
        $writedowns->proposeNightly();
    }
}
