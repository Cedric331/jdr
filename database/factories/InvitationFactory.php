<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignRole;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    public function definition(): array
    {
        return [
            'token' => Str::random(48),
            'email' => null,
            'campaign_id' => null,
            'invited_by_id' => User::factory(),
            'role' => CampaignRole::Joueur,
            'max_uses' => 1,
            'uses' => 0,
            'expires_at' => now()->addWeek(),
        ];
    }

    public function expiree(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function revoquee(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }

    public function epuisee(): static
    {
        return $this->state(fn () => ['max_uses' => 1, 'uses' => 1]);
    }
}
