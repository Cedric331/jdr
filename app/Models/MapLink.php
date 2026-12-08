<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Une route connue entre deux lieux de la carte.
 *
 * Sans sens : `place_a_id` < `place_b_id`, impose par le service, pour
 * qu'une route declaree deux fois dans les deux sens ne fasse qu'un trait.
 *
 * `traveled_at` dit qu'un deplacement l'a PARCOURUE : elle se dessine en
 * trait plein, quand une route seulement racontee reste en pointilles.
 *
 * @property int $id
 * @property int $campaign_id
 * @property int $place_a_id
 * @property int $place_b_id
 * @property ?Carbon $traveled_at
 */
#[Fillable(['campaign_id', 'place_a_id', 'place_b_id', 'traveled_at'])]
class MapLink extends Model
{
    protected function casts(): array
    {
        return [
            'traveled_at' => 'datetime',
        ];
    }
}
