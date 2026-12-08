<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un lieu que la table a decouvert, pose sur la carte du monde.
 *
 * Les coordonnees sont calculees par le serveur a la creation, puis ne
 * bougent JAMAIS : une carte dont les lieux se deplacent d'une seance a
 * l'autre n'est pas une carte.
 *
 * @property int $id
 * @property int $campaign_id
 * @property string $name
 * @property string $cle
 * @property float $x
 * @property float $y
 * @property ?array<int, string> $notes
 * @property ?Carbon $visited_at
 */
#[Fillable(['campaign_id', 'name', 'cle', 'x', 'y', 'notes', 'visited_at'])]
class MapPlace extends Model
{
    protected function casts(): array
    {
        return [
            'x' => 'float',
            'y' => 'float',
            'notes' => 'array',
            'visited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * Le nom tel qu'on le compare : minuscules, sans accents ni articles.
     *
     * « La Lampe Borgne », « la lampe borgne » et « Lampe Borgne » sont le
     * meme lieu : le MJ n'ecrit pas deux fois pareil, et chaque variante
     * creerait un doublon sur la carte.
     */
    public static function normaliser(string $nom): string
    {
        $plat = mb_strtolower(trim($nom));
        $plat = strtr($plat, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'œ' => 'oe',
            '’' => "'",
        ]);

        return trim((string) preg_replace('/^(le |la |les |l\')/', '', $plat));
    }
}
