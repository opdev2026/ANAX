<?php

use App\Jobs\ApplyMarkdownRules;
use App\Jobs\FlagOverduePurchaseOrders;
use App\Jobs\GenerateCloseoutReview;
use App\Jobs\GenerateReorderSuggestions;
use App\Jobs\GenerateReplenishmentTasks;
use App\Jobs\ProposeCycleCounts;
use App\Jobs\ProposeNrvWritedowns;
use App\Jobs\RecalculateAbcClasses;
use App\Jobs\RefreshAgreementStatuses;
use App\Jobs\RefreshCertificateStatuses;
use App\Jobs\StageLotsNightly;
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
Schedule::job(new StageLotsNightly)->dailyAt('01:00');
Schedule::job(new ApplyMarkdownRules)->dailyAt('01:30');
Schedule::job(new ProposeNrvWritedowns)->dailyAt('02:00');
Schedule::job(new GenerateCloseoutReview)->dailyAt('06:00');
