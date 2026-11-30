<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Character;
use App\Models\CharacterRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CharacterRevision>
 */
class CharacterRevisionFactory extends Factory
{
    protected $model = CharacterRevision::class;

    public function definition(): array
    {
        return [
            'character_id' => Character::factory(),
            'diff' => ['pv.actuels' => 12],
            'reason' => 'Coup de hache d un orque',
            'source' => 'mj',
        ];
    }
}
