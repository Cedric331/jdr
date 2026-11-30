<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MemoryLevel;
use App\Models\Campaign;
use App\Models\MemorySummary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemorySummary>
 */
class MemorySummaryFactory extends Factory
{
    protected $model = MemorySummary::class;

    public function definition(): array
    {
        $contenu = 'Les compagnons avaient quitte Bree sous la pluie.';

        return [
            'campaign_id' => Campaign::factory(),
            'level' => MemoryLevel::Scene,
            'content' => $contenu,
            'token_count' => (int) ceil(mb_strlen($contenu) / 3.6),
            'locked' => false,
        ];
    }

    public function campagne(): static
    {
        return $this->state(fn () => ['level' => MemoryLevel::Campagne, 'scene_id' => null]);
    }

    /** Un resume corrige a la main ne doit pas etre ecrase. */
    public function verrouille(): static
    {
        return $this->state(fn () => ['locked' => true]);
    }
}
