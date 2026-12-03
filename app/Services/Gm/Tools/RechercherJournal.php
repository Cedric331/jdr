<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Enums\JournalType;
use App\Models\Campaign;
use App\Models\JournalEntry;
use App\Models\Turn;

/**
 * Faits deja etablis : PNJ, lieux, objets, quetes, evenements, factions.
 *
 * Les regles exigent que tout ce qui a ete etabli reste vrai. Plutot que de
 * repeter la memoire de la campagne dans chaque prompt, on la rend
 * consultable : c'est ce qui permet a une campagne longue de rester
 * coherente sans que le cout par tour augmente avec son age.
 */
class RechercherJournal implements OutilDeLecture
{
    private const MAX_RESULTATS = 5;

    public function nom(): string
    {
        return 'rechercher_journal';
    }

    public function definition(Campaign $campagne): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Ce qui a deja ete etabli dans cette partie : PNJ '
                .'rencontres et leur attitude, lieux traverses et leurs distances, '
                .'objets trouves, quetes en cours, reputation par faction. '
                .'A consulter avant d\'inventer : ce qui est au journal fait foi.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'requete' => [
                        'type' => 'string',
                        'description' => 'Nom ou mots-cles recherches.',
                    ],
                    'type' => [
                        'type' => 'string',
                        'enum' => array_map(fn (JournalType $t) => $t->value, JournalType::cases()),
                        'description' => 'Restreindre a un type d\'entree. Facultatif.',
                    ],
                ],
                'required' => ['requete'],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $requete = trim((string) ($entree['requete'] ?? ''));
        $type = $entree['type'] ?? null;

        $entrees = JournalEntry::query()
            ->where('campaign_id', $campagne->id)
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->recherche($requete)
            ->limit(self::MAX_RESULTATS)
            ->get();

        return [
            'trouve' => $entrees->isNotEmpty(),
            'entrees' => $entrees->map(fn (JournalEntry $e) => [
                'type' => $e->type->value,
                'cle' => $e->key,
                'titre' => $e->title,
                'contenu' => $e->content,
                'statut' => $e->status,
                'meta' => $e->meta,
            ]),
        ];
    }
}
