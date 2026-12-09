<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Systemes\Registre;
use Database\Factories\CharacterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Personnage joueur ou non joueur.
 *
 * `sheet` est un JSON valide par le schema du systeme de regles. L'IA ne le
 * reecrit jamais en entier : elle envoie des modifications ciblees que le
 * serveur valide avant d'appliquer.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $user_id
 * @property CharacterKind $kind
 * @property string $name
 * @property array<array-key, mixed> $sheet
 * @property ?string $compact_line
 * @property ?string $appearance
 * @property CharacterStatus $status
 * @property int $version
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property SheetStatus $sheet_status
 * @property ?string $creation_brief
 * @property ?array<array-key, mixed> $creation_answers
 * @property ?array<array-key, mixed> $creation_echanges
 * @property ?array<array-key, mixed> $creation_roll
 * @property int $creation_attempts
 * @property ?Carbon $a_introduire_depuis
 */
#[Fillable([
    'campaign_id', 'user_id', 'kind', 'name', 'sheet', 'compact_line',
    'appearance', 'status', 'version', 'sheet_status', 'creation_brief',
    'creation_roll', 'creation_attempts', 'creation_answers',
    'creation_echanges', 'a_introduire_depuis',
])]
class Character extends Model
{
    /** @use HasFactory<CharacterFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => CharacterKind::class,
            'status' => CharacterStatus::class,
            'sheet_status' => SheetStatus::class,
            'sheet' => 'array',
            'creation_roll' => 'array',
            'creation_answers' => 'array',
            'creation_echanges' => 'array',
            // Pose quand la fiche d'un arrivant en cours de partie est
            // validee, efface une fois son entree jouee par le MJ.
            'a_introduire_depuis' => 'datetime',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Ou le personnage se trouve sur la carte du monde, si on le sait. */
    /** @return BelongsTo<MapPlace, $this> */
    public function mapPlace(): BelongsTo
    {
        return $this->belongsTo(MapPlace::class);
    }

    /** @return HasMany<CharacterRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(CharacterRevision::class);
    }

    /** @return HasMany<DiceRoll, $this> */
    public function diceRolls(): HasMany
    {
        return $this->hasMany(DiceRoll::class);
    }

    public function estPj(): bool
    {
        return $this->kind === CharacterKind::Pj;
    }

    /**
     * La fiche est-elle utilisable en jeu ?
     *
     * Une fiche en attente de generation existe en base mais n'a pas encore
     * de caracteristiques : elle ne doit entrer ni dans le prompt, ni dans
     * le panneau lateral.
     */
    public function estPrete(): bool
    {
        return $this->sheet_status === SheetStatus::Prete;
    }

    /**
     * Le dialogue de creation, du plus ancien au plus recent.
     *
     * @return array<int, array{de: string, texte: string}>
     */
    public function echangesDeCreation(): array
    {
        return array_values((array) ($this->creation_echanges ?? []));
    }

    /**
     * Les six valeurs tirees a la creation, telles que le serveur les a
     * sorties. Elles ne changent jamais.
     *
     * @return array<int, int>
     */
    public function valeursTirees(): array
    {
        return array_map('intval', (array) data_get($this->creation_roll, 'valeurs', []));
    }

    /**
     * Valeur d'une caracteristique (Force, Endurance, Dexterite,
     * Intelligence, Perception, Charisme).
     */
    public function caracteristique(string $nom): int
    {
        return (int) data_get($this->sheet, "caracteristiques.{$nom}", 0);
    }

    public function pvActuels(): int
    {
        return (int) data_get($this->sheet, 'pv.actuels', 0);
    }

    public function pvMax(): int
    {
        return (int) data_get($this->sheet, 'pv.max', 0);
    }

    /**
     * Le personnage possede-t-il une carte dans son inventaire ?
     *
     * La carte du monde est un OBJET du jeu (decision du 9 decembre 2026) :
     * elle s'achete ou se trouve, et l'onglet « Carte » de la salle ne
     * s'ouvre qu'a qui en tient une. La comparaison est sur le MOT entier,
     * sans casse ni accents : « Carte de la region », « carte marine »,
     * mais jamais « pancarte ».
     */
    public function possedeUneCarte(): bool
    {
        foreach ((array) data_get($this->sheet, 'inventaire', []) as $objet) {
            $nom = (string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet);

            $plat = mb_strtolower(
                (string) preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($nom, \Normalizer::FORM_D)),
            );

            if (preg_match('/\bcartes?\b/u', $plat) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * La fiche telle que le joueur la voit.
     *
     * Ce que le jeu en DEDUIT y est ajoute a l'affichage, jamais en base :
     * la charge portee se calcule depuis la Force et l'inventaire, et un
     * compte fige deviendrait faux au premier objet ramasse.
     *
     * @return array<string, mixed>|null
     */
    public function ficheAffichee(): ?array
    {
        $fiche = (array) $this->sheet;

        if ($fiche === []) {
            return null;
        }

        // `app()` et pas une dependance injectee : un modele Eloquent est
        // construit par Eloquent, jamais par le conteneur.
        return app(Registre::class)
            ->pourLaPartie($this->campaign)
            ->ficheEnrichie($fiche);
    }

    /**
     * Blessure grave : a un quart des PV maximum ou moins, le personnage
     * subit -3 a tous ses jets (regles, section 5).
     */
    public function estGravementBlesse(): bool
    {
        $max = $this->pvMax();

        return $max > 0 && $this->pvActuels() <= (int) floor($max / 4);
    }
}
