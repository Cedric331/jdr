<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImageStatus;
use Database\Factories\ImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Illustration generee. Module optionnel, ETEINT par defaut.
 *
 * Rien n'ecrit ici tant que les deux interrupteurs (global et par partie) ne
 * sont pas actifs.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $turn_id
 * @property ?int $character_id
 * @property string $prompt
 * @property string $provider
 * @property ?string $path
 * @property ImageStatus $status
 * @property float $cost_usd
 * @property string $requested_by
 * @property ?int $requested_by_user_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'character_id', 'prompt', 'provider', 'path',
    'status', 'cost_usd', 'requested_by', 'requested_by_user_id',
])]
class Image extends Model
{
    /** @use HasFactory<ImageFactory> */
    use HasFactory;

    /**
     * Les millisecondes comptent : elles rangent le fil.
     *
     * Sans elles, Eloquent tronque a la seconde, et un jet de des se
     * retrouve a egalite avec la narration qui le commente. Voir la
     * migration `affiner_l_horodatage_du_fil`.
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'status' => ImageStatus::class,
            'cost_usd' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Turn, $this> */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(Turn::class);
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
