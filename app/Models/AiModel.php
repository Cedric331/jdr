<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiUsage;
use Database\Factories\AiModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un modele utilisable, avec ce qu'il faut savoir pour l'appeler sans se
 * tromper.
 *
 * Les caracteristiques techniques vivent ici plutot qu'en dur dans le code :
 * changer de modele devient un geste d'administration, pas un deploiement.
 * C'est aussi ce qui permet a CostGuard de basculer vers un modele moins
 * cher sans rien coder de specifique.
 *
 * @property int $id
 * @property string $provider
 * @property string $model_id
 * @property string $label
 * @property array<array-key, mixed> $usages
 * @property ?array<array-key, mixed> $defaut_pour
 * @property bool $actif
 * @property int $cout_jetons
 * @property int $ordre
 * @property ?int $context_window
 * @property int $max_output_default
 * @property int $min_cacheable_tokens
 * @property bool $supporte_cache
 * @property bool $reflexion_active_par_defaut
 * @property bool $supporte_reflexion
 * @property string $mode_reflexion
 * @property bool $supporte_temperature
 * @property bool $supporte_effort
 * @property ?string $effort
 * @property bool $supporte_tool_choice
 * @property bool $prompt_prescriptif
 * @property bool $cloture_allegee
 * @property int $allers_retours_max
 * @property ?string $notes
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'provider', 'model_id', 'label', 'usages', 'defaut_pour', 'actif', 'ordre',
    'context_window', 'max_output_default', 'min_cacheable_tokens',
    'supporte_cache', 'reflexion_active_par_defaut', 'supporte_reflexion', 'mode_reflexion',
    'supporte_temperature', 'supporte_effort', 'effort', 'supporte_tool_choice', 'prompt_prescriptif',
    'cloture_allegee', 'allers_retours_max', 'notes',
])]
class AiModel extends Model
{
    /** @use HasFactory<AiModelFactory> */
    use HasFactory;

    protected $table = 'ai_models';

    protected function casts(): array
    {
        return [
            'usages' => 'array',
            'defaut_pour' => 'array',
            'actif' => 'boolean',
            'supporte_cache' => 'boolean',
            'reflexion_active_par_defaut' => 'boolean',
            'supporte_reflexion' => 'boolean',
            'supporte_temperature' => 'boolean',
            'supporte_effort' => 'boolean',
            'supporte_tool_choice' => 'boolean',
            'prompt_prescriptif' => 'boolean',
            'cloture_allegee' => 'boolean',
        ];
    }

    /** @param Builder<AiModel> $query */
    public function scopeActif(Builder $query): void
    {
        $query->where('actif', true);
    }

    /** @param Builder<AiModel> $query */
    public function scopePourUsage(Builder $query, AiUsage $usage): void
    {
        $query->whereJsonContains('usages', $usage->value);
    }

    public function sertA(AiUsage $usage): bool
    {
        return in_array($usage->value, $this->usages ?? [], true);
    }

    /**
     * Modeles proposables pour un usage, dans l'ordre d'affichage.
     *
     * @return Collection<int, AiModel>
     */
    public static function disponiblesPour(AiUsage $usage): Collection
    {
        return self::query()
            ->actif()
            ->pourUsage($usage)
            ->orderBy('ordre')
            ->get();
    }

    public static function parIdentifiant(string $modelId): ?self
    {
        return self::query()->where('model_id', $modelId)->first();
    }

    /**
     * Le modele retenu par defaut pour un usage.
     *
     * On cherche d'abord un modele explicitement marque comme defaut pour
     * cet usage ; a defaut seulement, le premier de la liste. Sans quoi le
     * modele de narration et celui des resumes se disputeraient la premiere
     * place du meme classement.
     */
    public static function defautPour(AiUsage $usage): ?self
    {
        $explicite = self::query()
            ->actif()
            ->pourUsage($usage)
            ->whereJsonContains('defaut_pour', $usage->value)
            ->orderBy('ordre')
            ->first();

        return $explicite ?? self::query()
            ->actif()
            ->pourUsage($usage)
            ->orderBy('ordre')
            ->first();
    }

    /**
     * Le modele actif le moins cher pour un usage.
     *
     * C'est ce que CostGuard retient quand le budget approche de sa limite.
     * Le classement se fait sur la somme entree + sortie par million de
     * tokens : approximatif, mais suffisant pour departager deux modeles
     * dont l'un coute trois fois l'autre.
     */
    public static function moinsCherPour(AiUsage $usage): ?self
    {
        return self::query()
            ->actif()
            ->pourUsage($usage)
            ->get()
            ->sortBy(fn (self $modele) => $modele->coutIndicatifParMTok())
            ->first();
    }

    public function prixCourant(): ?AiPrice
    {
        return AiPrice::envigueur($this->provider, $this->model_id);
    }

    /**
     * Repere de cout, uniquement pour classer des modeles entre eux.
     *
     * Le cout reel d'un tour depend du taux de lecture du cache et du
     * rapport entree/sortie : il se lit dans `ai_calls`, pas ici.
     */
    public function coutIndicatifParMTok(): float
    {
        $prix = $this->prixCourant();

        if ($prix === null) {
            // Un modele sans tarif connu ne doit jamais etre choisi comme
            // « le moins cher » : on le relegue en dernier.
            return PHP_FLOAT_MAX;
        }

        return (float) $prix->input_usd_per_mtok + (float) $prix->output_usd_per_mtok;
    }

    public function nomComplet(): string
    {
        return "{$this->label} ({$this->model_id})";
    }
}
