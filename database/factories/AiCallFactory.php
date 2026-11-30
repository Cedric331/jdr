<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Models\AiCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCall>
 */
class AiCallFactory extends Factory
{
    protected $model = AiCall::class;

    public function definition(): array
    {
        return [
            'provider' => 'anthropic',
            'model' => 'modele-cher',
            'purpose' => AiPurpose::Narration,
            'status' => AiCallStatus::Ok,
            'input_tokens' => 1200,
            'cache_read_tokens' => 7800,
            'output_tokens' => 600,
            'cost_usd' => 0.02,
        ];
    }

    public function refuse(): static
    {
        return $this->state(fn () => [
            'status' => AiCallStatus::Refuse,
            'cost_usd' => 0,
        ]);
    }
}
