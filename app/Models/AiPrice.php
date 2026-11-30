<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Grille tarifaire. AUCUN tarif n'est code en dur ailleurs.
 *
 * Les prix sont par million de tokens, comme les grilles publiques.
 */
#[Fillable([
    'provider', 'model', 'input_usd_per_mtok', 'output_usd_per_mtok',
    'cache_write_5m_usd_per_mtok', 'cache_write_1h_usd_per_mtok',
    'cache_read_usd_per_mtok', 'image_usd_per_unit', 'batch_multiplier',
    'effective_from', 'note',
])]
class AiPrice extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'input_usd_per_mtok' => 'decimal:4',
            'output_usd_per_mtok' => 'decimal:4',
            'cache_write_5m_usd_per_mtok' => 'decimal:4',
            'cache_write_1h_usd_per_mtok' => 'decimal:4',
            'cache_read_usd_per_mtok' => 'decimal:4',
            'image_usd_per_unit' => 'decimal:4',
            'batch_multiplier' => 'decimal:2',
        ];
    }

    /**
     * Tarif en vigueur pour un modele a une date donnee.
     *
     * Un appel passe reste chiffre au tarif de son jour, meme apres un
     * changement de prix.
     */
    public static function envigueur(
        string $provider,
        string $model,
        ?Carbon $date = null,
    ): ?self {
        return self::query()
            ->where('provider', $provider)
            ->where('model', $model)
            ->whereDate('effective_from', '<=', $date ?? now())
            ->orderByDesc('effective_from')
            ->first();
    }
}
