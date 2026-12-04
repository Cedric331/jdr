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
     * Qui parle : `piper`, `openai`, ou rien quand le serveur se tait.
     *
     * L'interface doit pouvoir le DIRE au joueur. Une voix locale ne fait
     * sortir aucun mot du recit de la machine, une voix distante si : le
     * panneau de reglages ne peut pas promettre la meme chose dans les deux
     * cas, et c'est a lui de savoir lequel.
     */
    public function moteur(): string;

    /**
     * Rend l'audio du texte, ou null si la synthese n'a pas abouti.
     *
     * L'appelant n'a pas a savoir pourquoi : service eteint, injoignable ou
     * texte refuse, la reponse est la meme et le navigateur reprend la main
     * avec sa propre voix.
     *
     * `$voix` est un identifiant du catalogue. Inconnu ou absent, c'est la
     * voix par defaut qui parle : une preference perimee ne doit pas rendre
     * la table muette.
     */
    public function synthetiser(string $texte, ?string $voix = null): ?string;

    /** Identifiant de la voix servie par defaut, pour l'afficher au joueur. */
    public function voix(): ?string;

    /**
     * Le CONTENEUR de l'audio rendu : `wav` ou `mp3`.
     *
     * Il n'etait ecrit nulle part et valait `wav` partout, ce qui faisait
     * huit megaoctets et demi pour une narration ordinaire. Le joueur
     * attendait le telechargement autant que la synthese, et le payait a
     * chaque timbre, puisque le chemin du cache porte la voix.
     *
     * Le moteur decide : Piper ne rend que du WAV, le moteur distant sait
     * compresser. Le chemin du fichier, le type MIME servi et la purge
     * suivent cette reponse, et personne d'autre n'a besoin de savoir.
     */
    public function format(): string;

    /**
     * Le catalogue des voix proposees au joueur.
     *
     * Le choix est une PREFERENCE D'ECOUTE, propre a chacun : le texte reste
     * le meme pour toute la table, seul le timbre change. Une voix de
     * narration est affaire de gout, et aucune ne convient a tout le monde.
     *
     * `qualite` dit au joueur ce qu'il va entendre AVANT de l'entendre :
     * les moteurs melangent des voix recentes, qui prennent une direction
     * de jeu, et des voix d'une generation precedente, qui la subissent.
     * L'ecart s'entend, et choisir a l'oreille coute un essai par voix.
     *
     * @return list<array{id: string, libelle: string, genre: string, qualite: string}>
     */
    public function voixDisponibles(): array;

    /**
     * Ce qui, HORS TEXTE ET TIMBRE, change le son rendu.
     *
     * Le fichier est garde sous l'empreinte du texte, et c'est ce qui fait
     * qu'une narration ecoutee par quatre joueurs n'est payee qu'une fois.
     * Mais le texte n'est pas seul a decider du son : le modele et la
     * direction de jeu aussi. Corriger la direction sans toucher a la cle
     * aurait donc servi les anciens fichiers, indefiniment, et la
     * correction n'aurait s'entendu que sur les narrations neuves.
     *
     * Court : il entre dans un nom de fichier.
     */
    public function empreinteDeDirection(): string;

    /**
     * Le timbre qui parlera si personne ne choisit, SANS aller-retour.
     *
     * Il nomme le repertoire du cache : « pas de preference » doit se
     * ranger sous le meme nom qu'un choix explicite du meme timbre, sinon
     * le meme son se synthetise deux fois. Mais le savoir doit etre
     * GRATUIT : null quand il faudrait interroger le service pour
     * repondre, et le cache retombe alors sur un repertoire neutre.
     * Payer un aller-retour a chaque ecoute pour economiser une
     * synthese occasionnelle serait un marche de dupes.
     */
    public function timbreParDefaut(): ?string;
}
