<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class ApprovalSettings extends Settings
{
    public int $default_escalation_minutes;

    public int $approval_reminder_minutes;

    public static function group(): string
    {
        return 'approvals';
    }
}
