<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AiPrice;
use Illuminate\Database\Seeder;

/**
 * Grille tarifaire de depart.
 *
 * C'est le SEUL endroit du depot ou des tarifs apparaissent, et ce n'est
 * qu'une amorce : la table est modifiable dans Filament, et `effective_from`
 * permet d'ajouter une nouvelle grille sans effacer l'ancienne, pour que les
 * appels passes restent chiffres au tarif de leur jour.
 *
 * VALEURS A VERIFIER sur la page tarifs d'Anthropic avant la premiere vraie
 * partie. Verifiees le 30 novembre 2026 contre la documentation officielle,
 * mais un tarif bouge.
 *
 * Les coefficients de cache suivent la regle d'Anthropic : ecriture x1,25
 * pour 5 minutes, x2 pour 1 heure, lecture x0,1.
 */
class AiPriceSeeder extends Seeder
{
    public function run(): void
    {
        $modeles = [
            [
                'provider' => 'anthropic',
                'model' => 'claude-sonnet-5',
                'entree' => 2.00,
                'sortie' => 10.00,
                'note' => 'Narration et creation de fiches. Les 2,00 / 10,00 annonces '
                    .'comme tarif d\'introduction sont devenus le tarif STANDARD : la '
                    .'hausse a 3,00 / 15,00 prevue au 01/09/2026 n\'a pas eu lieu.',
            ],
            [
                'provider' => 'anthropic',
                'model' => 'claude-haiku-4-5',
                'entree' => 1.00,
                'sortie' => 5.00,
                'note' => 'Resumes, compactage, recapitulatif de seance. Sert aussi '
                    .'de repli quand le budget approche de sa limite.',
            ],
            [
                'provider' => 'anthropic',
                'model' => 'claude-opus-5',
                'entree' => 5.00,
                'sortie' => 25.00,
                'note' => 'Narration de qualite superieure. Modele eteint par defaut '
                    .'dans le registre : nettement plus cher.',
            ],
        ];

        foreach ($modeles as $modele) {
            AiPrice::updateOrCreate(
                [
                    'provider' => $modele['provider'],
                    'model' => $modele['model'],
                    'effective_from' => '2026-01-01',
                ],
                [
                    'input_usd_per_mtok' => $modele['entree'],
                    'output_usd_per_mtok' => $modele['sortie'],
                    'cache_write_5m_usd_per_mtok' => round($modele['entree'] * 1.25, 4),
                    'cache_write_1h_usd_per_mtok' => round($modele['entree'] * 2.00, 4),
                    'cache_read_usd_per_mtok' => round($modele['entree'] * 0.10, 4),
                    'image_usd_per_unit' => null,
                    'batch_multiplier' => 0.50,
                    'note' => $modele['note'],
                ],
            );
        }

        // Le module images est eteint : la ligne existe pour que la grille
        // soit complete le jour ou on l'allume, avec un prix volontairement
        // nul tant qu'il n'a pas ete verifie chez OpenAI.
        AiPrice::updateOrCreate(
            [
                'provider' => 'openai',
                'model' => 'image',
                'effective_from' => '2026-01-01',
            ],
            [
                'input_usd_per_mtok' => 0,
                'output_usd_per_mtok' => 0,
                'cache_write_5m_usd_per_mtok' => 0,
                'cache_write_1h_usd_per_mtok' => 0,
                'cache_read_usd_per_mtok' => 0,
                'image_usd_per_unit' => 0,
                'batch_multiplier' => 1.00,
                'note' => 'Module images eteint. Prix a renseigner chez OpenAI avant de l\'allumer.',
            ],
        );
    }
}
