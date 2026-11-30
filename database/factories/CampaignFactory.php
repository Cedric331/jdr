<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Ruleset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    public function definition(): array
    {
        $titre = 'La Compagnie de '.fake()->firstName();

        return [
            'title' => $titre,
            'slug' => Str::slug($titre).'-'.Str::random(6),
            'ruleset_id' => Ruleset::factory(),
            'owner_id' => User::factory(),
            'status' => CampaignStatus::EnCours,
            'world_prompt' => 'Troisieme Age, environs de Bree. Ton sombre et realiste.',
            'settings' => Campaign::REGLAGES_PAR_DEFAUT,
        ];
    }

    public function enPause(): static
    {
        return $this->state(fn () => ['status' => CampaignStatus::EnPause]);
    }

    /** Partie dont le module images est allume (il reste eteint globalement). */
    public function avecImages(): static
    {
        return $this->state(fn (array $attributs) => [
            'settings' => [...$attributs['settings'], 'images_enabled' => true],
        ]);
    }
}
