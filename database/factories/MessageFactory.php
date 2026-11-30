<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory(),
            'turn_id' => null,
            'author_type' => AuthorType::Joueur,
            'user_id' => User::factory(),
            'character_id' => null,
            'channel' => MessageChannel::Public,
            'content' => fake()->sentence(),
            'compacted' => false,
        ];
    }

    public function priveMj(): static
    {
        return $this->state(fn () => ['channel' => MessageChannel::PriveMj]);
    }

    /** Jamais envoye a l'IA. */
    public function horsJeu(): static
    {
        return $this->state(fn () => ['channel' => MessageChannel::HorsJeu]);
    }

    /** Question de regles : envoyee a l'IA, mais hors-fiction. */
    public function horsFiction(): static
    {
        return $this->state(fn () => [
            'channel' => MessageChannel::PriveMj,
            'meta' => ['hors_fiction' => true],
        ]);
    }

    public function duMj(): static
    {
        return $this->state(fn () => [
            'author_type' => AuthorType::Mj,
            'user_id' => null,
        ]);
    }

    public function compacte(): static
    {
        return $this->state(fn () => ['compacted' => true]);
    }
}
