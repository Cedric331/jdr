<?php

declare(strict_types=1);

namespace App\Services\Gm\Tools;

use App\Models\Campaign;
use App\Models\Turn;

/**
 * Fiche complete d'un personnage, joueur ou non.
 *
 * Seule la `compact_line` est injectee a chaque tour ; le reste de la fiche
 * se demande. C'est ce qui evite de payer l'inventaire complet de quatre
 * personnages a chaque echange.
 */
class ConsulterFiche implements OutilDeLecture
{
    public function nom(): string
    {
        return 'consulter_fiche';
    }

    public function definition(Campaign $campagne): array
    {
        return [
            'name' => $this->nom(),
            'description' => 'Fiche complete d\'un personnage joueur ou non joueur : '
                .'caracteristiques, PV, Defense, inventaire avec solidite, '
                .'niveau, XP, argent, etats et sequelles. A consulter avant de '
                .'resoudre une action qui depend de ce que le personnage '
                .'possede ou de son etat.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'personnage' => [
                        'type' => 'string',
                        'description' => 'Nom du personnage, tel qu\'il apparait dans la partie.',
                    ],
                ],
                'required' => ['personnage'],
            ],
        ];
    }

    public function executer(array $entree, Campaign $campagne, ?Turn $tour = null): array
    {
        $nom = trim((string) ($entree['personnage'] ?? ''));

        $personnage = $campagne->characters()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($nom)])
            ->first();

        if ($personnage === null) {
            // On rend la main avec les noms connus plutot qu'une erreur
            // seche : l'IA corrigera d'elle-meme au lieu d'inventer.
            return [
                'trouve' => false,
                'message' => "Aucun personnage nomme « {$nom} » dans cette partie.",
                'personnages_connus' => $campagne->characters()->pluck('name'),
            ];
        }

        return [
            'trouve' => true,
            'nom' => $personnage->name,
            'type' => $personnage->kind->value,
            'statut' => $personnage->status->value,
            'fiche' => $personnage->sheet,
        ];
    }
}
