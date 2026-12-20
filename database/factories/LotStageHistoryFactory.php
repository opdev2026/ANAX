<?php

namespace Database\Factories;

use App\Enums\LotStage;
use App\Models\Lot;
use App\Models\LotStageHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LotStageHistory>
 */
class LotStageHistoryFactory extends Factory
{
    /**
     * @var class-string<LotStageHistory>
     */
    protected $model = LotStageHistory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lot_id' => Lot::factory(),
            'from_stage' => LotStage::Available,
            'to_stage' => LotStage::ShortDated,
            'days_to_expiry' => 45,
            'reason' => LotStageHistory::REASON_NIGHTLY,
        ];
    }
}
