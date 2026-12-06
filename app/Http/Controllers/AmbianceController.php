<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Jeu\AmbianceSonore;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sert les fichiers de la bibliotheque d'ambiances.
 *
 * Le nom vient du navigateur et n'entre jamais tel quel dans un chemin :
 * le service le compare au catalogue reel du dossier. `response()->file()`
 * accepte les requetes de plage, comme la voix : une boucle d'ambiance
 * doit jouer sa premiere seconde sans attendre le telechargement complet.
 *
 * Ces sons ne sont pas des secrets de partie, seulement du decor : la
 * route demande un compte, rien de plus.
 */
class AmbianceController extends Controller
{
    public function ecouter(string $nom, AmbianceSonore $ambiances): BinaryFileResponse
    {
        $fichier = $ambiances->fichier($nom);

        abort_if($fichier === null, 404);

        return response()->file($fichier, [
            // Le meme fichier sert toutes les tables : le navigateur peut
            // le garder un jour entier sans risque.
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
