<?php

namespace App\Services\Approvals;

use RuntimeException;

class ApprovalException extends RuntimeException
{
    public static function notAwaitingDecision(): self
    {
        return new self('This approval request is no longer awaiting a decision.');
    }

    public static function selfApprovalNotAllowed(): self
    {
        return new self('You cannot decide an approval request you requested.');
    }

    public static function notEligible(): self
    {
        return new self('You are not an eligible approver for this request (permission or limit).');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required to reject an approval request.');
    }

    public static function invalidPin(): self
    {
        return new self('The approver PIN is incorrect.');
    }
}
