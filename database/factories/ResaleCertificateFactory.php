<?php

namespace Database\Factories;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Models\Customer;
use App\Models\ResaleCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResaleCertificate>
 */
class ResaleCertificateFactory extends Factory
{
    /**
     * @var class-string<ResaleCertificate>
     */
    protected $model = ResaleCertificate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'type' => CertificateType::ResalePermit,
            'number' => fake()->unique()->numerify('RP-########'),
            'state' => 'CA',
            'issued_on' => now()->subYear()->toDateString(),
            'expires_on' => now()->addYear()->toDateString(),
            'verified_by' => null,
            'verified_at' => null,
            'status' => CertificateStatus::Pending,
        ];
    }

    /**
     * A verified permit that expires in the given number of days (negative for a permit already past its date).
     */
    public function validPermit(int $expiresInDays = 365): static
    {
        return $this->state(fn (): array => [
            'status' => CertificateStatus::Valid,
            'expires_on' => now()->addDays($expiresInDays)->toDateString(),
            'verified_at' => now(),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => CertificateStatus::Pending]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => CertificateStatus::Rejected]);
    }

    public function governmentId(): static
    {
        return $this->state(fn (): array => ['type' => CertificateType::GovernmentId]);
    }
}
