<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\JournalType;
use App\Models\Campaign;
use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    protected $model = JournalEntry::class;

    public function definition(): array
    {
        $titre = fake()->words(3, true);

        return [
            'campaign_id' => Campaign::factory(),
            'turn_id' => null,
            'type' => JournalType::Lieu,
            'key' => Str::slug($titre).'-'.Str::random(5),
            'title' => Str::ucfirst($titre),
            'content' => fake()->paragraph(),
            'status' => null,
            'meta' => null,
        ];
    }

    public function pnj(string $attitude = 'neutre'): static
    {
        return $this->state(fn () => [
            'type' => JournalType::Pnj,
            'meta' => ['attitude' => $attitude],
        ]);
    }

    public function quete(): static
    {
        return $this->state(fn () => [
            'type' => JournalType::Quete,
            'status' => 'en_cours',
        ]);
    }
}
