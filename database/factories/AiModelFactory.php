<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Models\AiPrice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiModel>
 */
class AiModelFactory extends Factory
{
    protected $model = AiModel::class;

    public function definition(): array
    {
        return [
            'provider' => 'anthropic',
            'model_id' => 'modele-test-'.Str::random(6),
            'label' => 'Modèle de test',
            'usages' => [AiUsage::Narration->value],
            'defaut_pour' => null,
            'actif' => true,
            'ordre' => 1,
            'context_window' => 200_000,
            'max_output_default' => 900,
            'min_cacheable_tokens' => 1024,
            'supporte_cache' => true,
            'reflexion_active_par_defaut' => false,
            'supporte_reflexion' => true,
            'supporte_temperature' => false,
            'supporte_effort' => true,
            // Nul : le modele suit le reglage global, comme en production.
            'effort' => null,
            'supporte_tool_choice' => true,
            'prompt_prescriptif' => false,
            'cloture_allegee' => false,
            'allers_retours_max' => 8,
        ];
    }

    public function pour(AiUsage ...$usages): static
    {
        return $this->state(fn () => [
            'usages' => array_map(fn (AiUsage $u) => $u->value, $usages),
        ]);
    }

    public function defautPour(AiUsage $usage): static
    {
        return $this->state(fn (array $attributs) => [
            'usages' => array_unique([...$attributs['usages'], $usage->value]),
            'defaut_pour' => [$usage->value],
        ]);
    }

    public function inactif(): static
    {
        return $this->state(fn () => ['actif' => false]);
    }

    /** Modele dont la reflexion est active si on ne l'eteint pas. */
    public function reflexionParDefaut(): static
    {
        return $this->state(fn () => ['reflexion_active_par_defaut' => true]);
    }

    public function avecPrix(float $entree, float $sortie): static
    {
        return $this->afterCreating(function (AiModel $modele) use ($entree, $sortie): void {
            AiPrice::create([
                'provider' => $modele->provider,
                'model' => $modele->model_id,
                'input_usd_per_mtok' => $entree,
                'output_usd_per_mtok' => $sortie,
                'cache_write_5m_usd_per_mtok' => $entree * 1.25,
                'cache_write_1h_usd_per_mtok' => $entree * 2,
                'cache_read_usd_per_mtok' => $entree * 0.1,
                'batch_multiplier' => 0.5,
                'effective_from' => '2026-01-01',
            ]);
        });
    }
}
