<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Models\Campaign;
use App\Models\User;

/**
 * Tout ce que le site sait d'un compte, en un seul fichier.
 *
 * L'export par partie existait, mais la portabilite ne se tient pas partie
 * par partie : un joueur membre de cinq tables devait telecharger cinq
 * fichiers, et aucun ne portait l'identite du compte. Celui-ci rassemble
 * l'identite, les preferences, les preuves d'acceptation, et l'export de
 * chaque partie ou le joueur a sa place, avec les memes scopes que le fil :
 * ce que ce joueur peut lire, rien de plus.
 */
class ExportDeCompte
{
    public function __construct(
        private readonly ExportDeCampagne $exportDeCampagne,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function pour(User $joueur): array
    {
        return [
            'exporte_le' => now()->toDateTimeString(),
            'compte' => [
                'nom' => $joueur->name,
                'adresse' => $joueur->email,
                'cree_le' => $joueur->created_at?->toDateTimeString(),
                'adresse_verifiee_le' => $joueur->email_verified_at?->toDateTimeString(),
                'conditions_acceptees_le' => $joueur->cgu_acceptees_at?->toDateTimeString(),
                'age_minimum_declare_le' => $joueur->age_minimum_declare_at?->toDateTimeString(),
            ],
            'preferences' => [
                'lecture' => $joueur->reglages_lecture,
                'notifications' => $joueur->notifications,
            ],
            'parties' => $this->parties($joueur),
        ];
    }

    /**
     * Les parties ou le joueur a sa place : les siennes et celles qu'il a
     * rejointes, sans doublon quand il heberge une table ou il joue aussi.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parties(User $joueur): array
    {
        return Campaign::query()
            ->where('owner_id', $joueur->id)
            ->orWhereHas('members', fn ($q) => $q->whereKey($joueur->id))
            ->orderBy('id')
            ->get()
            ->map(fn (Campaign $partie) => $this->exportDeCampagne->pour($partie, $joueur))
            ->all();
    }
}
