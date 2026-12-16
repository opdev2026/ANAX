<?php

namespace Database\Factories;

use App\Enums\UnitCode;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductUnit>
 */
class ProductUnitFactory extends Factory
{
    /**
     * @var class-string<ProductUnit>
     */
    protected $model = ProductUnit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'unit_of_measure_id' => UnitOfMeasureFactory::ensure(UnitCode::Piece)->getKey(),
            'factor' => 1,
            'can_buy' => false,
            'can_sell' => true,
            'can_sell_retail' => false,
            'is_default_purchase' => false,
            'is_default_sale' => false,
        ];
    }

    /**
     * The base unit (piece): factor 1.
     */
    public function piece(): static
    {
        return $this->ofCode(UnitCode::Piece, 1);
    }

    public function package(int $piecesPerPackage = 6): static
    {
        return $this->ofCode(UnitCode::Package, $piecesPerPackage);
    }

    public function dozen(): static
    {
        return $this->ofCode(UnitCode::Dozen, 12);
    }

    public function carton(int $piecesPerCarton = 24): static
    {
        return $this->ofCode(UnitCode::Carton, $piecesPerCarton);
    }

    /**
     * Pallet factor = cartons per pallet x carton factor, as the form computes it.
     */
    public function pallet(int $cartonsPerPallet = 40, int $piecesPerCarton = 24): static
    {
        return $this->ofCode(UnitCode::Pallet, $cartonsPerPallet * $piecesPerCarton);
    }

    public function buyable(): static
    {
        return $this->state(fn (): array => ['can_buy' => true, 'is_default_purchase' => true]);
    }

    public function defaultSale(): static
    {
        return $this->state(fn (): array => ['is_default_sale' => true]);
    }

    public function retail(): static
    {
        return $this->state(fn (): array => ['can_sell_retail' => true]);
    }

    public function notSellable(): static
    {
        return $this->state(fn (): array => ['can_sell' => false]);
    }

    private function ofCode(UnitCode $code, int $factor): static
    {
        return $this->state(fn (): array => [
            'unit_of_measure_id' => UnitOfMeasureFactory::ensure($code)->getKey(),
            'factor' => $factor,
        ]);
    }
}
