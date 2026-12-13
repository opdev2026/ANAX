<?php

namespace Database\Factories;

use App\Models\DocumentSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSequence>
 */
class DocumentSequenceFactory extends Factory
{
    /**
     * @var class-string<DocumentSequence>
     */
    protected $model = DocumentSequence::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_type' => fake()->unique()->word(),
            'prefix' => strtoupper(fake()->lexify('??')),
            'next_number' => 1,
            'padding' => 6,
            'reset_yearly' => true,
            'current_year' => now()->year,
        ];
    }

    public function nonResetting(): static
    {
        return $this->state(fn (): array => ['reset_yearly' => false]);
    }
}
