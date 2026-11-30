<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\DiceRoll;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiceRoll>
 */
class DiceRollFactory extends Factory
{
    protected $model = DiceRoll::class;

    public function definition(): array
    {
        $de = fake()->numberBetween(1, 20);
        $modificateur = fake()->numberBetween(0, 5);

        return [
            'campaign_id' => Campaign::factory(),
            'expression' => $modificateur > 0 ? "1d20+{$modificateur}" : '1d20',
            // Meme forme que ce que rend DiceRoller : le fil rejoue le jet
            // a partir de ce detail.
            'results' => [['des' => 20, 'resultats' => [$de]]],
            'modifier' => $modificateur,
            'total' => $de + $modificateur,
            'difficulty' => 12,
            'critical_success' => $de === 20,
            'critical_failure' => $de === 1,
            'reason' => 'Jet de test',
        ];
    }

    /** Un 20 naturel : reussite critique (regles, section 3). */
    public function critique(): static
    {
        return $this->state(fn (array $attributs) => [
            'results' => [['des' => 20, 'resultats' => [20]]],
            'total' => 20 + $attributs['modifier'],
            'critical_success' => true,
            'critical_failure' => false,
        ]);
    }

    /** Un 1 naturel : echec critique. */
    public function echecCritique(): static
    {
        return $this->state(fn (array $attributs) => [
            'results' => [['des' => 20, 'resultats' => [1]]],
            'total' => 1 + $attributs['modifier'],
            'critical_success' => false,
            'critical_failure' => true,
        ]);
    }

    /** Degats, soins, butin : rien a reussir ou a rater. */
    public function sansDifficulte(): static
    {
        return $this->state(fn () => ['difficulty' => null]);
    }
}
