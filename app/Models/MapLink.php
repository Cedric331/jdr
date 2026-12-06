<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une route connue entre deux lieux de la carte.
 *
 * Sans sens : `place_a_id` < `place_b_id`, impose par le service, pour
 * qu'une route declaree deux fois dans les deux sens ne fasse qu'un trait.
 *
 * @property int $id
 * @property int $campaign_id
 * @property int $place_a_id
 * @property int $place_b_id
 */
#[Fillable(['campaign_id', 'place_a_id', 'place_b_id'])]
class MapLink extends Model {}
