<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Estimation du nombre de tokens, HORS LIGNE.
 *
 * Deux usages, tous deux sans appel a l'API :
 *  - mesurer les sections de regles a l'import, pour savoir ce qu'on
 *    injecte et ce qu'on laisse derriere un outil ;
 *  - donner a CostGuard de quoi estimer le cout AVANT l'appel.
 *
 * L'estimation est volontairement PESSIMISTE : elle surevalue legerement.
 * Un plafond de budget ne doit jamais etre franchi parce qu'on avait
 * sous-estime la taille du prompt. Les chiffres exacts arrivent de toute
 * facon dans la reponse de l'API et sont ecrits dans `ai_calls`.
 */
class TokenEstimator
{
    /**
     * Caracteres par token pour du francais avec le tokeniseur de Claude.
     *
     * Mesure empirique : le francais tourne autour de 3,7 a 3,9 caracteres
     * par token, un peu moins que l'anglais a cause des accents et des mots
     * plus longs. On retient 3,6 pour rester du cote prudent.
     */
    private const CARACTERES_PAR_TOKEN = 3.6;

    /** Marge de securite supplementaire. */
    private const MARGE = 1.05;

    /**
     * Surcout de structure d'un message dans l'API (role, balises).
     */
    private const SURCOUT_PAR_MESSAGE = 4;

    public function estimer(string $texte): int
    {
        if ($texte === '') {
            return 0;
        }

        $caracteres = mb_strlen($texte);

        return (int) ceil($caracteres / self::CARACTERES_PAR_TOKEN * self::MARGE);
    }

    /**
     * Estimation d'une liste de blocs de texte, avec le surcout de structure.
     *
     * @param  array<int, string>  $textes
     */
    public function estimerBlocs(array $textes): int
    {
        $total = 0;

        foreach ($textes as $texte) {
            $total += $this->estimer($texte) + self::SURCOUT_PAR_MESSAGE;
        }

        return $total;
    }

    /**
     * Un prefixe de cette taille est-il assez long pour etre mis en cache ?
     *
     * En dessous du minimum, l'API ignore le point de cache SANS PREVENIR :
     * on paie l'ecriture sans jamais pouvoir relire.
     *
     * Le minimum est propre au modele et vit dans le registre `ai_models` ;
     * il est passe en argument pour que ce service reste calculable sans
     * base de donnees.
     */
    public function estCacheable(int $tokens, int $minimumDuModele): bool
    {
        return $minimumDuModele > 0 && $tokens >= $minimumDuModele;
    }
}
