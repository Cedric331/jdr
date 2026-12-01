<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\PlayerNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Le carnet personnel d'un joueur.
 *
 * Deux choses le distinguent du reste de l'application.
 *
 * Il repond en JSON, et c'est la seule route du jeu a le faire. Une sauvegarde
 * automatique part a chaque pause de frappe : la rendre par une redirection
 * Inertia referait rendre la salle entiere, donc reinitialiser le fil, au
 * risque de couper une narration en cours de diffusion. Un carnet ne doit
 * pas pouvoir interrompre la partie.
 *
 * Et il est STRICTEMENT personnel : la partie autorise l'acces, mais la ligne
 * est toujours cherchee sur l'identifiant de celui qui demande. Il n'existe
 * aucun chemin, meme pour l'hote, qui lise le carnet d'un autre.
 */
class NoteController extends Controller
{
    /** Assez pour une seance de prise de notes, pas assez pour un roman. */
    private const MAX = 20000;

    public function update(Request $requete, Campaign $partie): JsonResponse
    {
        $this->authorize('view', $partie);

        $donnees = $requete->validate([
            'contenu' => ['present', 'nullable', 'string', 'max:'.self::MAX],
        ]);

        $note = PlayerNote::updateOrCreate(
            ['campaign_id' => $partie->id, 'user_id' => Auth::id()],
            ['content' => $donnees['contenu']],
        );

        // L'heure vient du serveur : c'est elle qui fait foi, et l'afficher
        // est la seule preuve qu'a le joueur que son texte est bien parti.
        return response()->json([
            'enregistreA' => $note->updated_at?->toIso8601String(),
        ]);
    }
}
