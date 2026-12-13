<?php

namespace App\Events;

use App\Models\ApprovalRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ApprovalDecided
{
    use Dispatchable, SerializesModels;

    public function __construct(public ApprovalRequest $approvalRequest) {}
}
