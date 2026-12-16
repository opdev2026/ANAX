<?php

use App\Jobs\RefreshAgreementStatuses;
use App\Jobs\RefreshCertificateStatuses;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('approvals:escalate')->everyFiveMinutes();
Schedule::job(new RefreshAgreementStatuses)->dailyAt('01:00');
Schedule::job(new RefreshCertificateStatuses)->dailyAt('01:05');
