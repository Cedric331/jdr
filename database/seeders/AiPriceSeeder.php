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
 * pour 5 minutes, x2 pour 1 heure, lecture x0,1. Les modeles les plus
 * recents lisent a x0,05 : la ligne le precise alors explicitement.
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
                'model' => 'claude-opus-5-5',
                'entree' => 4.00,
                'sortie' => 20.00,
                // La lecture du cache suit un coefficient de 0,05 et non 0,1
                // sur ce modele : 0,20 au lieu de 0,40. C'est ce qui rend un
                // tour moins cher qu'on ne le croirait.
                'cache_lecture' => 0.20,
                'note' => 'Narration par defaut. Deux fois le prix de Sonnet 5 en '
                    .'sortie, mais lecture de cache quatre fois moins chere.',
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
                    // Le coefficient de lecture vaut 0,1 sur la plupart des
                    // modeles, mais 0,05 sur les plus recents : la ligne peut
                    // l'imposer plutot que de le deduire.
                    'cache_read_usd_per_mtok' => $modele['cache_lecture']
                        ?? round($modele['entree'] * 0.10, 4),
                    'image_usd_per_unit' => null,
                    'batch_multiplier' => 0.50,
                    'note' => $modele['note'],
                ],
            );
        }

        // Les images se facturent au TOKEN, comme la narration : la taille
        // et la qualite ne sont pas un tarif a part, elles sont un nombre
        // de tokens de sortie, et le fournisseur les renvoie. Une ligne
        // ordinaire de la grille suffit donc, et `image_usd_per_unit` ne
        // sert plus qu'aux modeles anciens, qui ne comptaient rien.
        AiPrice::updateOrCreate(
            [
                'provider' => 'openai',
                'model' => (string) config('jdr.images.modele', 'gpt-image-2'),
                'effective_from' => '2026-12-01',
            ],
            [
                'input_usd_per_mtok' => 8.0000,
                'output_usd_per_mtok' => 30.0000,
                'cache_write_5m_usd_per_mtok' => 0,
                'cache_write_1h_usd_per_mtok' => 0,
                'cache_read_usd_per_mtok' => 2.0000,
                'image_usd_per_unit' => null,
                'batch_multiplier' => 0.50,
                'note' => 'Tarifs publics OpenAI du 4 decembre 2026. A confronter a la facture reelle.',
            ],
        );
    }
}
