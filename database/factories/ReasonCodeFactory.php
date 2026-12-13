<?php

namespace Database\Factories;

use App\Enums\ReasonCodeType;
use App\Models\ReasonCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReasonCode>
 */
class ReasonCodeFactory extends Factory
{
    /**
     * @var class-string<ReasonCode>
     */
    protected $model = ReasonCode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'type' => fake()->randomElement(ReasonCodeType::cases()),
            'code' => Str::upper(Str::slug($name, '_')),
            'name' => Str::title($name),
            'requires_photo' => false,
            'is_active' => true,
        ];
    }

    public function ofType(ReasonCodeType $type): static
    {
        return $this->state(fn (): array => ['type' => $type]);
    }

    public function requiresPhoto(): static
    {
        return $this->state(fn (): array => ['requires_photo' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
