<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\JournalType;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Faits durables, consultes par l'outil `rechercher_journal`.
 *
 * Jamais repetes dans les resumes : c'est precisement ce qui evite de payer
 * la memoire de la campagne a chaque tour.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $turn_id
 * @property JournalType $type
 * @property string $key
 * @property string $title
 * @property string $content
 * @property ?string $status
 * @property ?array<array-key, mixed> $meta
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'type', 'key', 'title', 'content', 'status',
    'meta',
])]
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => JournalType::class,
            'meta' => 'array',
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

    /** @param Builder<JournalEntry> $query */
    public function scopeRecherche(Builder $query, string $terme): void
    {
        $terme = trim($terme);

        if ($terme === '') {
            return;
        }

        $query->whereFullText(['title', 'content'], $terme, ['mode' => 'boolean']);
    }

    /**
     * Une quete SOLDEE ne se rappelle plus : accomplie, echouee ou
     * abandonnee, elle appartient au passe. Le critere est ICI et nulle
     * part ailleurs : le rappel des fils ouverts et la carte doivent
     * repondre pareil, sinon l'un promettrait ce que l'autre ignore.
     */
    public function estSoldee(): bool
    {
        $statut = str_replace(
            ['é', 'è', 'ê'], 'e',
            mb_strtolower(trim((string) $this->status)),
        );

        return in_array($statut, [
            'accomplie', 'accompli', 'reussie', 'echouee', 'abandonnee',
            'terminee', 'resolue',
        ], true);
    }

    /**
     * Attitude d'un PNJ envers le groupe (regles, section 9).
     */
    public function attitude(): ?string
    {
        return data_get($this->meta, 'attitude');
    }

    /**
     * Les faits de l'entree, separes du recit.
     *
     * Le MJ les pose dans `meta` plutot que dans `contenu` : ecrits en
     * prose, l'attitude d'un PNJ et ses points de vie se noient dans le
     * texte, et le joueur doit les y chercher a chaque fois.
     *
     * L'ordre est fixe ici, pas rendu tel que le MJ l'a envoye : une fiche
     * dont les lignes changent de place d'une entree a l'autre ne se lit
     * pas d'un coup d'oeil.
     *
     * @return array<int, array{cle: string, libelle: string, valeur: string}>
     */
    public function faits(): array
    {
        $libelles = [
            'role' => 'Rôle',
            'lieu' => 'Lieu',
            'objectif' => 'Objectif',
            'distance' => 'Distance',
            'pv' => 'Points de vie',
            'equipement' => 'Équipement',
            'reputation' => 'Réputation',
            'danger' => 'Danger',
        ];

        $faits = [];

        foreach ($libelles as $cle => $libelle) {
            $valeur = data_get($this->meta, $cle);

            if (blank($valeur)) {
                continue;
            }

            $faits[] = [
                'cle' => $cle,
                'libelle' => $libelle,
                'valeur' => (string) $valeur,
            ];
        }

        return $faits;
    }

    /**
     * La date du calendrier au moment ou l'entree a ete ecrite.
     *
     * C'est celle que les joueurs retiennent, et elle n'a rien a voir avec
     * l'heure reelle : une seance de deux heures peut couvrir trois
     * semaines de voyage. Posee une fois, a la premiere ecriture.
     */
    public function dateDeJeu(): ?string
    {
        $date = data_get($this->meta, 'date_de_jeu');

        return filled($date) ? (string) $date : null;
    }
}
