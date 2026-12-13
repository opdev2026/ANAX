<?php

namespace App\Console\Commands;

use App\Services\Approvals\ApprovalService;
use Illuminate\Console\Command;

class EscalateOverdueApprovals extends Command
{
    /**
     * @var string
     */
    protected $signature = 'approvals:escalate';

    /**
     * @var string
     */
    protected $description = 'Escalate approval requests that have waited past their rule deadline';

    public function handle(ApprovalService $approvals): int
    {
        $count = $approvals->escalateOverdue();

        $this->info("Escalated {$count} approval request(s).");

        return self::SUCCESS;
    }
}
