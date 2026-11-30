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
     * Caracteres par token, MESURE contre l'API.
     *
     * La valeur precedente, 3,6, venait d'un ordre de grandeur sur les
     * anciens modeles. Le premier vrai appel l'a dementie : 11 768
     * caracteres ont produit 5 468 tokens d'entree sur Sonnet 5, soit
     * 2,15 caracteres par token. Nous sous-evaluions de 37 %, et c'est le
     * sens dangereux : un plafond peut etre franchi sans que le garde-fou
     * le voie venir.
     *
     * Deux raisons a l'ecart. Les modeles recents utilisent un tokeniseur
     * qui produit environ 30 % de tokens de plus a texte egal. Et les
     * schemas JSON des outils sont denses en ponctuation, donc bien plus
     * couteux que de la prose.
     *
     * On retient 2,2, legerement sous la mesure, pour surevaluer plutot que
     * l'inverse. Affiner par modele serait possible, les anciens modeles
     * etant moins gourmands, mais surevaluer Haiku n'a pas de consequence :
     * il est bon marche et ne sert qu'a des taches ponctuelles.
     */
    private const CARACTERES_PAR_TOKEN = 2.2;

    /** Marge de securite supplementaire. */
    private const MARGE = 1.05;

    /**
     * Surcout de structure d'un message dans l'API (role, balises).
     */
    private const SURCOUT_PAR_MESSAGE = 4;

    /**
     * Ce que l'API ajoute d'elle-meme des qu'un outil est declare.
     *
     * Anthropic insere un prompt systeme d'activation des outils, compte
     * entre 286 et 500 tokens selon le modele. Il ne figure nulle part dans
     * ce qu'on envoie, mais il est facture.
     */
    public const SURCOUT_OUTILS = 500;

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
