<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

/**
 * Synthese vocale d'un texte.
 *
 * Le moteur ne doit JAMAIS etre choisi dans le code du jeu : une voix
 * locale, une voix payante ou aucune voix du tout se remplacent ici.
 * L'implementation inerte est liee par defaut, et l'interface se tait
 * alors en rendant null.
 */
interface SpeechProvider
{
    public function estActif(): bool;

    /**
     * Rend l'audio du texte, ou null si la synthese n'a pas abouti.
     *
     * L'appelant n'a pas a savoir pourquoi : service eteint, injoignable ou
     * texte refuse, la reponse est la meme et le navigateur reprend la main
     * avec sa propre voix.
     */
    public function synthetiser(string $texte): ?string;

    /** Nom de la voix servie, pour l'afficher au joueur. */
    public function voix(): ?string;
}
