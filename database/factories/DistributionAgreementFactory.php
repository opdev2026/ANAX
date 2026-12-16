<?php

namespace Database\Factories;

use App\Enums\AgreementStatus;
use App\Models\DistributionAgreement;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DistributionAgreement>
 */
class DistributionAgreementFactory extends Factory
{
    /**
     * @var class-string<DistributionAgreement>
     */
    protected $model = DistributionAgreement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'title' => fake()->words(3, true).' agreement',
            'status' => AgreementStatus::Active,
            'territory' => ['CA', 'NV'],
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addYear()->toDateString(),
            'is_exclusive' => false,
            'pricing_terms' => 'Net cost per case, reviewed quarterly.',
            'rebate_terms' => [],
            'alert_days_before_end' => 60,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => AgreementStatus::Draft]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => AgreementStatus::Expired,
            'starts_on' => now()->subYear()->toDateString(),
            'ends_on' => now()->subDay()->toDateString(),
        ]);
    }

    public function endingIn(int $days): static
    {
        return $this->state(fn (): array => [
            'status' => AgreementStatus::Active,
            'ends_on' => now()->addDays($days)->toDateString(),
        ]);
    }

    public function exclusive(): static
    {
        return $this->state(fn (): array => ['is_exclusive' => true]);
    }
}
