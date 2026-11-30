<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tarifs de test.
 *
 * Les chiffres ici n'ont aucune valeur de reference : les vrais tarifs
 * vivent en base, jamais dans le code.
 *
 * @extends Factory<AiPrice>
 */
class AiPriceFactory extends Factory
{
    protected $model = AiPrice::class;

    public function definition(): array
    {
        return [
            'provider' => 'anthropic',
            'model' => 'modele-test',
            'input_usd_per_mtok' => 3.0,
            'output_usd_per_mtok' => 15.0,
            'cache_write_5m_usd_per_mtok' => 3.75,
            'cache_write_1h_usd_per_mtok' => 6.0,
            'cache_read_usd_per_mtok' => 0.3,
            'image_usd_per_unit' => 0,
            'batch_multiplier' => 0.5,
            'effective_from' => now()->subYear(),
        ];
    }
}
