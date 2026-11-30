<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ImageStatus;
use App\Models\Campaign;
use App\Models\Image;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Image>
 */
class ImageFactory extends Factory
{
    protected $model = Image::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'prompt' => 'dark fantasy painting, cinematic lighting, a rainy inn',
            'provider' => 'openai',
            'path' => 'illustrations/'.fake()->uuid().'.png',
            'status' => ImageStatus::Generee,
            'cost_usd' => 0.011,
            'requested_by' => 'mj',
        ];
    }

    public function enAttente(): static
    {
        return $this->state(fn () => [
            'status' => ImageStatus::EnAttente,
            'path' => null,
            'cost_usd' => 0,
        ]);
    }

    public function echouee(): static
    {
        return $this->state(fn () => [
            'status' => ImageStatus::Echouee,
            'path' => null,
        ]);
    }
}
