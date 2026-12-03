<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AuthorType;
use App\Models\Campaign;
use App\Services\Jeu\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bouton « Illustrer cette scene ».
 *
 * Soumis exactement aux memes limites que les demandes du MJ : quota de
 * seance, budget images, et les deux interrupteurs. Un joueur ne peut pas
 * contourner un plafond en cliquant plus vite.
 */
class ImageController extends Controller
{
    public function __construct(
        private readonly ImageService $images,
    ) {}

    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('view', $partie);

        $donnees = $request->validate([
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        // Demande AVANT d'appeler : le service refuserait de la meme facon,
        // mais sans dire lequel des quatre verrous a parle.
        $refus = $this->images->refus($partie);

        if ($refus !== null) {
            return back()->with('erreur', $refus);
        }

        $image = $this->images->demander(
            campagne: $partie,
            prompt: $donnees['description'] ?? $this->derniereNarration($partie),
            tour: $partie->tourCourant(),
            demandeur: Auth::user(),
        );

        if ($image === null) {
            return back()->with('erreur', "L'illustration n'a pas pu être demandée.");
        }

        return back()->with('succes', 'Illustration demandee. Elle arrivera sans interrompre la partie.');
    }

    /**
     * A defaut de description, on illustre ce que le MJ vient de raconter.
     */
    private function derniereNarration(Campaign $partie): string
    {
        return (string) $partie->messages()
            ->where('author_type', AuthorType::Mj)
            ->latest('id')
            ->value('content');
    }
}
