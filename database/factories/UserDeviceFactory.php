<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserDevice>
 */
class UserDeviceFactory extends Factory
{
    /**
     * @var class-string<UserDevice>
     */
    protected $model = UserDevice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'fingerprint' => fake()->sha1(),
            'user_agent' => fake()->userAgent(),
            'ip' => fake()->ipv4(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
