<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TurnParticipationStatus;
use App\Models\Campaign;
use App\Services\Jeu\TurnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Validation du tour par les joueurs.
 *
 * En phase 1, un tour qui remplit ses conditions reste simplement ouvert :
 * c'est la phase 2 qui branchera ResoudreTourJob ici. Toute la mecanique de
 * « qui est attendu » est deja en place et testee.
 */
class TurnController extends Controller
{
    public function __construct(
        private readonly TurnService $tours,
    ) {}

    public function valider(Campaign $partie): RedirectResponse
    {
        return $this->marquer($partie, TurnParticipationStatus::Valide);
    }

    public function passer(Campaign $partie): RedirectResponse
    {
        return $this->marquer($partie, TurnParticipationStatus::Passe);
    }

    /**
     * L'hote resout sans attendre les retardataires.
     *
     * Reserve a l'hote : cette action declenchera un appel facture.
     */
    /**
     * Relance un tour que la resolution a laisse en echec.
     *
     * Reserve a l'hote : c'est un appel facture. Les actions des joueurs
     * sont conservees, seule la reponse du MJ avait manque.
     */
    public function relancer(Campaign $partie): RedirectResponse
    {
        $this->authorize('forcerResolution', $partie);

        $tour = $partie->tourCourant();

        if ($tour === null || ! $this->tours->relancer($tour)) {
            return back()->with('erreur', 'Aucun tour en échec à relancer.');
        }

        return back()->with('succes', 'Résolution relancée.');
    }

    public function forcer(Campaign $partie): RedirectResponse
    {
        $this->authorize('forcerResolution', $partie);

        $tour = $partie->tourCourant();

        if ($tour === null) {
            return back();
        }

        // Forcer est un geste de l'hote : il leve aussi la suspension posee
        // par un refus de budget, sinon le tour resterait inerte apres que
        // les reglages ont ete ajustes.
        if ($tour->budget_refused_at !== null) {
            $tour->forceFill(['budget_refused_at' => null])->save();
        }

        foreach ($this->tours->attendus($tour) as $joueur) {
            $tour->participants()->updateExistingPivot($joueur['id'], [
                'status' => TurnParticipationStatus::Passe->value,
                'ready_at' => now(),
            ]);
        }

        // Forcer, c'est declencher un appel facture : l'hote en est
        // informe sans ambiguite.
        $this->tours->resoudreSiNecessaire($tour->fresh());

        return back()->with('succes', 'Tour forcé : le MJ résout sans attendre les retardataires.');
    }

    private function marquer(Campaign $partie, TurnParticipationStatus $statut): RedirectResponse
    {
        $this->authorize('view', $partie);

        $tour = $partie->tourCourant();

        if ($tour === null) {
            return back();
        }

        $this->tours->marquer($tour, Auth::user(), $statut);

        return back();
    }
}
