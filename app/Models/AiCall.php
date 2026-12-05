<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use Database\Factories\AiCallFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mesure d'un appel a une API d'IA.
 *
 * Ecrite deux fois : par CostGuard avant l'appel (statut `estime`, ou
 * `refuse` si un plafond est atteint), puis completee avec les compteurs
 * reels apres la reponse.
 *
 * @property int $id
 * @property ?int $campaign_id
 * @property ?int $turn_id
 * @property ?int $ruleset_id
 * @property string $provider
 * @property string $model
 * @property ?string $served_model
 * @property AiPurpose $purpose
 * @property ?string $prompt_version
 * @property int $input_tokens
 * @property int $cache_write_tokens
 * @property int $cache_read_tokens
 * @property int $output_tokens
 * @property int|null $recit_signes
 * @property int|null $reflexion_signes
 * @property int|null $outils_signes
 * @property int|null $allers_retours
 * @property bool|null $cloture_rendue
 * @property bool|null $cloture_relancee
 * @property string|null $stop_reason
 * @property int $images
 * @property float $estimated_cost_usd
 * @property float $cost_usd
 * @property ?int $latency_ms
 * @property ?string $cache_ttl
 * @property bool $batched
 * @property AiCallStatus $status
 * @property ?array<array-key, mixed> $error_payload
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'ruleset_id', 'provider', 'model', 'served_model', 'purpose',
    'prompt_version', 'input_tokens', 'cache_write_tokens',
    'cache_read_tokens', 'output_tokens', 'recit_signes', 'reflexion_signes',
    'outils_signes', 'allers_retours', 'cloture_rendue', 'cloture_relancee',
    'stop_reason', 'images', 'estimated_cost_usd',
    'cost_usd', 'latency_ms', 'cache_ttl', 'batched', 'status',
    'error_payload',
])]
class AiCall extends Model
{
    /** @use HasFactory<AiCallFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'purpose' => AiPurpose::class,
            'status' => AiCallStatus::class,
            'error_payload' => 'array',
            'batched' => 'boolean',
            'cloture_rendue' => 'boolean',
            'cloture_relancee' => 'boolean',
            'estimated_cost_usd' => 'decimal:6',
            'cost_usd' => 'decimal:6',
        ];
    }

    /**
     * La part de la sortie qui est arrivee a la table.
     *
     * Le reste (reflexion du modele, formulaires d'outils) est paye au meme
     * tarif de sortie et attendu a la meme vitesse. Nul si l'appel est
     * anterieur a la mesure : on rend alors null plutot que zero, qui
     * ferait croire a un tour sans recit.
     */
    public function partDuRecit(): ?float
    {
        if ($this->recit_signes === null) {
            return null;
        }

        $total = $this->recit_signes + (int) $this->reflexion_signes + (int) $this->outils_signes;

        return $total > 0 ? $this->recit_signes / $total : 0.0;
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

    /** @return BelongsTo<Ruleset, $this> */
    public function ruleset(): BelongsTo
    {
        return $this->belongsTo(Ruleset::class);
    }

    /**
     * Total des tokens d'entree, cache compris.
     */
    public function tokensEntree(): int
    {
        return $this->input_tokens
            + $this->cache_write_tokens
            + $this->cache_read_tokens;
    }

    /**
     * Part de l'entree servie depuis le cache.
     *
     * C'est l'indicateur principal du projet : on vise plus de 60 %.
     */
    public function tauxCacheLecture(): float
    {
        $total = $this->tokensEntree();

        return $total > 0 ? $this->cache_read_tokens / $total : 0.0;
    }

    /**
     * Appels reellement factures.
     *
     * Un appel `refuse` n'a jamais atteint l'API : il ne compte pas dans un
     * budget, mais reste visible pour comprendre pourquoi un tour a bloque.
     *
     * @param  Builder<AiCall>  $query
     */
    public function scopeFacture(Builder $query): void
    {
        $query->whereIn('status', [AiCallStatus::Ok, AiCallStatus::Erreur]);
    }

    /**
     * Depense d'une partie depuis une date donnee.
     */
    public static function depenseCampagne(int $campaignId, ?Carbon $depuis = null): float
    {
        return (float) self::query()
            ->where('campaign_id', $campaignId)
            ->when($depuis, fn (Builder $q) => $q->where('created_at', '>=', $depuis))
            ->facture()
            ->sum('cost_usd');
    }

    /**
     * Depense globale du mois en cours, tous fournisseurs confondus.
     */
    public static function depenseMois(?Carbon $mois = null): float
    {
        $mois ??= now();

        return (float) self::query()
            ->whereBetween('created_at', [
                $mois->copy()->startOfMonth(),
                $mois->copy()->endOfMonth(),
            ])
            ->facture()
            ->sum('cost_usd');
    }
}
