<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TurnStatus;
use App\Models\Campaign;
use App\Models\Scene;
use App\Models\Turn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Turn>
 */
class TurnFactory extends Factory
{
    protected $model = Turn::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'scene_id' => Scene::factory(),
            'number' => 1,
            'status' => TurnStatus::Ouvert,
            'opened_at' => now(),
        ];
    }

    public function resolu(): static
    {
        return $this->state(fn () => [
            'status' => TurnStatus::Resolu,
            'resolved_at' => now(),
        ]);
    }

    public function enResolution(): static
    {
        return $this->state(fn () => [
            'status' => TurnStatus::EnResolution,
            'lock_token' => bin2hex(random_bytes(16)),
        ]);
    }
}
