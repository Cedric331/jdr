<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Services\Jeu\ChroniqueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ce qu'un personnage laisse au monde (regles, section 12).
 *
 * Rien n'entre dans la Chronique sans l'accord de son joueur : c'est son
 * personnage, et ce qui s'y inscrit sera relu par des tables qu'il ne
 * connait pas, dans des parties auxquelles il ne jouera peut-etre pas.
 *
 * L'entree est toujours cherchee sur l'identifiant de celui qui demande. Il
 * n'existe aucun chemin vers l'entree d'un autre, pas meme pour l'hote.
 */
class ChroniqueController extends Controller
{
    public function __construct(
        private readonly ChroniqueService $chronique,
    ) {}

    public function update(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('view', $partie);

        $donnees = $request->validate([
            'confirme' => ['required', 'boolean'],
        ]);

        $entree = $this->chronique->entreeDe($partie, Auth::user());

        if ($entree === null) {
            return back()->with('erreur', 'Aucune entrée de Chronique à confirmer.');
        }

        if ($donnees['confirme']) {
            $this->chronique->confirmer($entree);

            return back()->with(
                'succes',
                'Votre personnage entre dans la Chronique du monde. '
                .'Les prochaines parties s\'en souviendront.',
            );
        }

        $this->chronique->refuser($entree);

        return back()->with('succes', 'Rien ne sera inscrit. Son histoire reste à cette table.');
    }
}
