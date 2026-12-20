<?php

namespace Database\Seeders;

use App\Models\Lot;
use App\Models\User;
use App\Services\Expiry\LotStagingService;
use App\Support\Scheduling\SystemActor;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Stages the demo's dated lots once, so the expiry dashboard has stages to show. Skips quietly when there is no owner or
 * no dated stock.
 */
class ExpiryCloseoutDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! User::query()->where('is_active', true)->exists() || ! Lot::query()->whereNotNull('expires_on')->exists()) {
            $this->command?->info('Expiry demo skipped: no active owner or no dated lots.');

            return;
        }

        try {
            app(LotStagingService::class)->stageNightly(SystemActor::user());
        } catch (RuntimeException $exception) {
            $this->command?->info('Expiry demo skipped: '.$exception->getMessage());
        }
    }
}
