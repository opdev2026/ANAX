<?php

namespace Database\Factories;

use App\Enums\UnitCode;
use App\Models\UnitOfMeasure;
use Database\Seeders\UnitOfMeasureSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOfMeasure>
 */
class UnitOfMeasureFactory extends Factory
{
    /**
     * @var class-string<UnitOfMeasure>
     */
    protected $model = UnitOfMeasure::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return $this->attributesFor(UnitCode::Custom);
    }

    public function piece(): static
    {
        return $this->forCode(UnitCode::Piece);
    }

    public function forCode(UnitCode $code): static
    {
        return $this->state(fn (): array => $this->attributesFor($code));
    }

    /**
     * The shared unit row for a code (piece, carton, ...), created on first use.
     */
    public static function ensure(UnitCode $code): UnitOfMeasure
    {
        return UnitOfMeasure::query()->firstOrCreate(
            ['code' => $code->value],
            (new self)->attributesFor($code),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesFor(UnitCode $code): array
    {
        $definition = UnitOfMeasureSeeder::DEFINITIONS[$code->value] ?? [];

        return [
            'code' => $code->value,
            'name' => $definition['name'] ?? $code->getLabel(),
            'abbreviation' => $definition['abbreviation'] ?? $code->value,
            'is_base' => $definition['is_base'] ?? false,
        ];
    }
}
