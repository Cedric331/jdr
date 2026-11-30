<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

/**
 * Transcription audio cote SERVEUR.
 *
 * La commande vocale du projet n'en a pas besoin : elle s'appuie sur l'API
 * Web Speech du navigateur, native et gratuite, qui n'ajoute aucun token au
 * cout d'un tour. Une transcription serveur se facture a la minute et
 * viendrait s'ajouter au prix de chaque seance.
 *
 * L'interface existe quand meme, comme pour les images, pour que brancher
 * un service payant un jour — navigateur sans support, qualite insuffisante
 * sur les noms propres de Tolkien — ne demande qu'une liaison a changer
 * dans le conteneur.
 */
interface TranscriptionProvider
{
    public function estActif(): bool;

    /**
     * Transcrit un enregistrement et renvoie le texte.
     *
     * @param  string  $cheminAudio  Fichier sur le disque local
     * @return string|null Null si le service est eteint ou a echoue.
     */
    public function transcrire(string $cheminAudio, string $langue = 'fr'): ?string;
}
