<?php

namespace Database\Factories;

use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\Tags;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notes>
 */
#[UseModel(Notes::class)]
class NoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(),
            'tags' => $this->faker->randomElements(
                Tags::pluck('title')->toArray(),
                $this->faker->numberBetween(1, 4)
            ),
            // The discipline belongs to the same data space as the note.
            'discipline_id' => fn (array $attributes) => Disciplines::factory()->create([
                'access_token_id' => $attributes['access_token_id'] ?? null,
            ])->id,
            'impressions' => $this->faker->paragraph(),
            'life_experiences' => $this->faker->paragraph(),
            'summary' => $this->faker->paragraph(),
            'review_stage' => 1,
        ];
    }

    /**
     * Nota que ainda deve o resumo escrito à mão e por isso fica fora da fila.
     */
    public function withoutSummary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'summary' => null,
        ]);
    }

    /**
     * Nota que já está cobrando revisão na data informada.
     */
    public function dueOn(CarbonInterface|string $date, int $stage = 1): static
    {
        return $this->state(fn (array $attributes): array => [
            'review_stage' => $stage,
            'next_review_at' => $date instanceof CarbonInterface ? $date->toDateString() : $date,
            'consolidated_at' => null,
        ]);
    }

    /**
     * Nota que percorreu a escada inteira e saiu da fila.
     */
    public function consolidated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'review_stage' => 5,
            'next_review_at' => null,
            'consolidated_at' => now(),
        ]);
    }
}
