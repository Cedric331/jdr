<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SceneStatus;
use App\Models\Campaign;
use App\Models\Scene;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Scene>
 */
class SceneFactory extends Factory
{
    protected $model = Scene::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'number' => 1,
            'title' => "L'auberge du Poney Fringant",
            'status' => SceneStatus::EnCours,
            'summary' => null,
        ];
    }

    public function terminee(): static
    {
        return $this->state(fn () => ['status' => SceneStatus::Terminee]);
    }
}
