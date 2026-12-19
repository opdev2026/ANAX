<?php

use App\Jobs\FlagOverduePurchaseOrders;
use App\Jobs\GenerateReorderSuggestions;
use App\Jobs\GenerateReplenishmentTasks;
use App\Jobs\ProposeCycleCounts;
use App\Jobs\RecalculateAbcClasses;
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
Schedule::job(new GenerateReorderSuggestions)->dailyAt('05:00');
Schedule::job(new FlagOverduePurchaseOrders)->dailyAt('05:30');
Schedule::job(new GenerateReplenishmentTasks)->hourly();
Schedule::job(new ProposeCycleCounts)->weeklyOn(1, '06:00');
Schedule::job(new RecalculateAbcClasses)->monthlyOn(1, '04:00');
