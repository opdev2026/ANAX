<?php

namespace Database\Factories;

use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Models\PaymentTerm;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /**
     * @var class-string<Vendor>
     */
    protected $model = Vendor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'code' => 'V'.fake()->unique()->numerify('####'),
            'legal_name' => $name,
            'dba_name' => null,
            'type' => fake()->randomElement(VendorType::cases()),
            'status' => VendorStatus::Active,
            'hold_reason' => null,
            'tax_id' => fake()->numerify('##-#######'),
            'is_1099_eligible' => false,
            'payment_term_id' => PaymentTerm::factory(),
            'lead_time_days' => fake()->numberBetween(3, 21),
            'minimum_order_cents' => 50000,
            'email' => fake()->unique()->companyEmail(),
            'phone' => fake()->numerify('(###) ###-####'),
            'website' => null,
            'remit_to_address' => ['line1' => fake()->streetAddress(), 'city' => fake()->city(), 'state' => 'CA', 'zip' => fake()->postcode()],
            'notes' => null,
        ];
    }

    public function onHold(string $reason = 'Missing W-9'): static
    {
        return $this->state(fn (): array => ['status' => VendorStatus::OnHold, 'hold_reason' => $reason]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => VendorStatus::Inactive]);
    }

    public function eligible1099(): static
    {
        return $this->state(fn (): array => ['is_1099_eligible' => true]);
    }

    public function closeoutSource(): static
    {
        return $this->state(fn (): array => ['type' => VendorType::CloseoutSource]);
    }
}
