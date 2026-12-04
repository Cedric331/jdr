<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Models\Campaign;
use App\Services\Ai\ImageResult;

/**
 * Generation d'illustrations. Module OPTIONNEL, eteint par defaut.
 *
 * L'interface existe des la v1 pour que la phase 4 n'ait qu'a changer une
 * liaison dans le conteneur, sans toucher a la logique de jeu.
 */
interface ImageProvider
{
    /**
     * Le module peut-il servir pour cette partie ?
     *
     * DEUX interrupteurs doivent etre actifs : le global (config) et celui de
     * la partie (settings). Tant que ce n'est pas le cas, rien n'est genere
     * et surtout le champ `demande_image` n'est pas ajoute au schema de
     * `cloturer_tour` : le module n'ajoute alors aucun token au prompt.
     */
    public function estActif(Campaign $campagne): bool;

    /**
     * Genere une illustration.
     *
     * Le resultat porte le chemin de stockage, le modele qui a REELLEMENT
     * repondu et ce qu'il a consomme : sans ces deux derniers, l'image ne
     * peut pas etre chiffree, et un cout nul rendrait le garde-fou du
     * budget muet.
     *
     * @param  array<string, mixed>  $options
     * @return ImageResult|null Null si rien n'a ete genere (module eteint,
     *                          quota atteint, echec).
     */
    public function generer(Campaign $campagne, string $prompt, array $options = []): ?ImageResult;

    /**
     * Le modele qui servirait maintenant.
     *
     * Rendu a part pour que l'administration puisse l'afficher sans
     * declencher d'appel.
     *
     * @param  array<string, mixed>  $options
     */
    public function modele(array $options = []): string;
}
