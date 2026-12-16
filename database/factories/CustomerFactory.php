<?php

namespace Database\Factories;

use App\Enums\CreditStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Models\ResaleCertificate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Retail customers are active immediately. Wholesale customers start pending approval, as the workflow does.
 * Account numbers come from the document sequence, so tests seed DocumentSequenceSeeder first.
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @var class-string<Customer>
     */
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => CustomerType::Retail,
            'status' => CustomerStatus::Active,
            'business_name' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => fake()->numerify('(###) ###-####'),
            'email' => fake()->unique()->safeEmail(),
            'payment_term_id' => fn (): int => PaymentTerm::query()->firstOrCreate(
                ['code' => 'COD'],
                ['name' => 'Cash on delivery', 'type' => 'cod', 'net_days' => 0, 'is_active' => true],
            )->getKey(),
            'credit_limit_cents' => 0,
            'credit_status' => CreditStatus::Ok,
            'balance_cents' => 0,
            'overdue_cents' => 0,
            'assigned_seller_id' => null,
            'is_tax_exempt' => false,
            'min_shelf_life_days' => null,
            'first_order_discount_used' => false,
            'source' => 'counter',
        ];
    }

    public function wholesale(): static
    {
        return $this->state(fn (): array => [
            'type' => CustomerType::Wholesale,
            'status' => CustomerStatus::PendingApproval,
            'business_name' => fake()->company(),
        ]);
    }

    /**
     * A wholesale account that has passed approval.
     */
    public function approvedWholesale(): static
    {
        return $this->wholesale()->state(fn (): array => [
            'status' => CustomerStatus::Active,
            'approved_at' => now(),
        ]);
    }

    public function online(): static
    {
        return $this->state(fn (): array => ['type' => CustomerType::Online, 'source' => 'online']);
    }

    public function rejected(string $reason = 'Permit could not be verified'): static
    {
        return $this->state(fn (): array => ['status' => CustomerStatus::Rejected, 'rejection_reason' => $reason]);
    }

    public function onHold(string $reason = 'Past-due review'): static
    {
        return $this->state(fn (): array => ['status' => CustomerStatus::OnHold, 'hold_reason' => $reason]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => CustomerStatus::Inactive]);
    }

    public function assignedTo(User $seller): static
    {
        return $this->state(fn (): array => ['assigned_seller_id' => $seller->getKey()]);
    }

    public function withBusinessName(string $name): static
    {
        return $this->state(fn (): array => ['business_name' => $name]);
    }

    /**
     * A customer with a verified resale permit that expires after the given number of days from today.
     */
    public function withResalePermit(int $expiresInDays = 365): static
    {
        return $this->afterCreating(function (Customer $customer) use ($expiresInDays): void {
            ResaleCertificate::factory()
                ->validPermit($expiresInDays)
                ->create(['customer_id' => $customer->getKey()]);

            $customer->forceFill(['is_tax_exempt' => true])->saveQuietly();
        });
    }
}
