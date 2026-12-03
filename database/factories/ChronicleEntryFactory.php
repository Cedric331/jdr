<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ChronicleFate;
use App\Models\ChronicleEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChronicleEntry>
 */
class ChronicleEntryFactory extends Factory
{
    protected $model = ChronicleEntry::class;

    public function definition(): array
    {
        return [
            'character_id' => null,
            'campaign_id' => null,
            // La Chronique est cloisonnee par jeu : une entree sans systeme
            // n'apparaitrait dans aucune partie.
            'systeme' => 'terre-du-milieu',
            'name' => fake()->firstName(),
            'people' => 'Homme',
            'era' => 'Troisième Âge',
            'rank' => 'Rôdeur',
            'acts' => 'A défendu le gué de l\'Isen.',
            'fate' => ChronicleFate::Mort,
            'published' => false,
        ];
    }

    public function publiee(): static
    {
        return $this->state(fn () => ['published' => true]);
    }

    public function pourLeSysteme(string $systeme): static
    {
        return $this->state(fn () => ['systeme' => $systeme]);
    }
}
