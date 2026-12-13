<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @var class-string<User>
     */
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'password' => 'password',
            'status' => UserStatus::Active,
            'must_reset_password' => false,
            'has_email_authentication' => false,
        ];
    }

    public function invited(): static
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Invited,
            'password' => null,
        ]);
    }

    public function deactivated(): static
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Deactivated,
            'deactivated_at' => now(),
        ]);
    }

    public function mustResetPassword(): static
    {
        return $this->state(fn (): array => ['must_reset_password' => true]);
    }

    public function withPosPin(string $pin = '1234'): static
    {
        return $this->state(fn (): array => ['pos_pin' => Hash::make($pin)]);
    }

    public function withLoginHours(string $start = '08:00:00', string $end = '17:00:00'): static
    {
        return $this->state(fn (): array => [
            'login_hours_start' => $start,
            'login_hours_end' => $end,
        ]);
    }

    public function withAllowedIpRanges(array $ranges): static
    {
        return $this->state(fn (): array => ['allowed_ip_ranges' => $ranges]);
    }

    public function withAppAuthentication(): static
    {
        return $this->state(fn (): array => [
            'app_authentication_secret' => Str::random(32),
        ]);
    }
}
