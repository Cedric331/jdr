<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Ruleset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ruleset>
 */
class RulesetFactory extends Factory
{
    protected $model = Ruleset::class;

    public function definition(): array
    {
        return [
            'slug' => 'terre-du-milieu',
            'systeme' => 'terre-du-milieu',

            // Un systeme de regles est identifie par (slug, version). Deux
            // parties creees dans le meme test doivent donc pointer sur deux
            // versions distinctes, comme en production ou chaque import en
            // cree une nouvelle.
            'version' => fn () => (Ruleset::query()
                ->where('slug', 'terre-du-milieu')
                ->max('version') ?? 0) + 1,
            'label' => 'Terre du Milieu',
            'core_prompt' => "Tu es le maitre du jeu d'un jeu de role dans l'univers de Tolkien.",
            'core_prompt_tokens' => 1500,
            'source_path' => 'docs/regles.md',
            'source_hash' => hash('sha256', 'test'),
            'published_at' => now(),
        ];
    }

    /** Version non publiee : aucune partie ne peut s'y accrocher. */
    public function brouillon(): static
    {
        return $this->state(fn () => ['published_at' => null]);
    }

    /** Version reservee : seul un compte administrateur la voit. */
    public function reservee(): static
    {
        return $this->state(fn () => [
            'published_at' => null,
            'reserved_at' => now(),
        ]);
    }

    public function version(int $version): static
    {
        return $this->state(fn () => ['version' => $version]);
    }
}
