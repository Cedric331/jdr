<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Loyaute;
use App\Models\Campaign;
use App\Models\Companion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Companion>
 */
class CompanionFactory extends Factory
{
    protected $model = Companion::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'name' => 'Faelon',
            'kind' => 'compagnon',
            'combat_value' => 12,
            'hp' => 22,
            'hp_max' => 22,
            'weapon' => 'Lance (1d6)',
            'armor' => 'Cotte de mailles',
            'loyalty' => Loyaute::Amical,
            'count' => 1,
            'alive' => true,
        ];
    }

    public function troupe(int $combattants = 10): self
    {
        return $this->state(fn (): array => [
            'kind' => 'troupe',
            'name' => 'Dizaine de la porte est',
            'count' => $combattants,
        ]);
    }

    public function monture(): self
    {
        return $this->state(fn (): array => [
            'kind' => 'monture',
            'name' => 'Hasufel',
            // Cheval : 15 PV (regles, section 21).
            'hp' => 15,
            'hp_max' => 15,
            'weapon' => null,
            'armor' => null,
        ]);
    }
}
