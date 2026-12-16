<?php

namespace Database\Factories;

use App\Enums\CreditRequestStatus;
use App\Models\CreditRequest;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditRequest>
 */
class CreditRequestFactory extends Factory
{
    /**
     * @var class-string<CreditRequest>
     */
    protected $model = CreditRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'requested_by' => User::factory(),
            'requested_limit_cents' => 500000,
            'requested_payment_term_id' => fn (): int => PaymentTerm::query()->firstOrCreate(
                ['code' => 'NET30'],
                ['name' => 'Net 30', 'type' => 'net', 'net_days' => 30, 'is_active' => true],
            )->getKey(),
            'justification' => 'Regular monthly volume from this account.',
            'trade_references' => [['name' => 'Harbor Supply', 'phone' => '555-0100']],
            'status' => CreditRequestStatus::Pending,
            'approved_limit_cents' => null,
            'approved_payment_term_id' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => CreditRequestStatus::Approved, 'approved_limit_cents' => 500000]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => CreditRequestStatus::Rejected, 'decision_reason' => 'Not enough history']);
    }
}
