<?php

namespace Database\Factories;

use App\Enums\LabelPrintStatus;
use App\Enums\LabelType;
use App\Models\LabelPrintJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LabelPrintJob>
 */
class LabelPrintJobFactory extends Factory
{
    /**
     * @var class-string<LabelPrintJob>
     */
    protected $model = LabelPrintJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => LabelType::Pallet,
            'copies' => 1,
            'payload' => ['text' => '^XA^XZ'],
            'status' => LabelPrintStatus::Queued,
            'requested_by' => User::factory(),
        ];
    }

    public function printed(): static
    {
        return $this->state(fn (): array => ['status' => LabelPrintStatus::Printed, 'printed_at' => now()]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => LabelPrintStatus::Failed]);
    }
}
