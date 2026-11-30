<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Character>
 */
class CharacterFactory extends Factory
{
    protected $model = Character::class;

    public function definition(): array
    {
        // Fiche conforme aux regles : six caracteristiques, PV = 10 +
        // Endurance, Defense = 12 + Dexterite (+ bouclier).
        $endurance = fake()->numberBetween(8, 16);
        $dexterite = fake()->numberBetween(8, 16);
        $pvMax = 10 + $endurance;

        return [
            'campaign_id' => Campaign::factory(),
            'user_id' => User::factory(),
            'kind' => CharacterKind::Pj,
            'name' => fake()->firstName(),
            'status' => CharacterStatus::Vivant,
            'sheet' => [
                'peuple' => 'Homme',
                'origine' => 'Bree',
                'role' => 'Pisteur',
                'statut' => 'Vagabond',
                'caracteristiques' => [
                    'force' => fake()->numberBetween(8, 16),
                    'endurance' => $endurance,
                    'dexterite' => $dexterite,
                    'intelligence' => fake()->numberBetween(8, 16),
                    'perception' => fake()->numberBetween(8, 16),
                    'charisme' => fake()->numberBetween(8, 16),
                ],
                'pv' => ['actuels' => $pvMax, 'max' => $pvMax],
                'defense' => 12 + $dexterite,
                'niveau' => 1,
                'xp' => 0,
                'argent_pa' => fake()->numberBetween(10, 80),
                'inventaire' => [
                    ['nom' => 'Epee', 'degats' => '1d8', 'solidite' => 12],
                    ['nom' => 'Armure de cuir', 'protection' => 1, 'solidite' => 10],
                    ['nom' => 'Rations', 'quantite' => 3],
                ],
                'etats' => [],
                'sequelles' => [],
            ],
            'compact_line' => null,
            'version' => 1,
            'sheet_status' => SheetStatus::Prete,
        ];
    }

    /** Fiche demandee, pas encore ecrite par le MJ. */
    public function enAttente(): static
    {
        return $this->state(fn () => [
            'sheet_status' => SheetStatus::EnAttente,
            'sheet' => ['caracteristiques' => []],
            'creation_brief' => 'Un forgeron nain parti chercher son frere.',
            'creation_roll' => [
                'valeurs' => [14, 12, 11, 9, 16, 8],
                'fortune' => 42,
                'jets' => ['caracteristiques' => [14, 12, 11, 9, 16, 8], 'fortune_brute' => 42, 'multiplicateur' => 1.0],
            ],
        ]);
    }

    public function pnj(): static
    {
        return $this->state(fn () => [
            'kind' => CharacterKind::Pnj,
            'user_id' => null,
        ]);
    }

    public function mort(): static
    {
        return $this->state(fn (array $attributs) => [
            'status' => CharacterStatus::Mort,
            'sheet' => [
                ...$attributs['sheet'],
                'pv' => ['actuels' => 0, 'max' => $attributs['sheet']['pv']['max']],
            ],
        ]);
    }

    /** A un quart des PV ou moins : -3 a tous les jets. */
    public function gravementBlesse(): static
    {
        return $this->state(fn (array $attributs) => [
            'sheet' => [
                ...$attributs['sheet'],
                'pv' => [
                    'actuels' => (int) floor($attributs['sheet']['pv']['max'] / 4),
                    'max' => $attributs['sheet']['pv']['max'],
                ],
            ],
        ]);
    }
}
