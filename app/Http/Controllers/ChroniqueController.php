<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\ChronicleEntry;
use App\Services\Jeu\ChroniqueService;
use App\Systemes\Registre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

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
        private readonly Registre $systemes,
    ) {}

    /**
     * La Chronique entiere, page par page.
     *
     * Le registre n'en montre que les dernieres lignes ; ici vit tout ce
     * que les personnages d'avant ont laisse, par jeu, du plus recent au
     * plus ancien. Lecture seule : une entree ne s'ecrit que par la fin
     * d'un personnage, et ne se confirme que par son joueur.
     */
    public function index(Request $request): Response
    {
        $jeux = array_keys(config('jdr.systemes', []));

        $jeu = (string) $request->query('jeu', '');

        if (! in_array($jeu, $jeux, true)) {
            $jeu = '';
        }

        $entrees = ChronicleEntry::query()
            ->publiee()
            ->when($jeu !== '', fn ($q) => $q->where('systeme', $jeu))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ChronicleEntry $entree) => [
                'id' => $entree->id,
                'nom' => $entree->name,
                'peuple' => $entree->people,
                'epoque' => $entree->era,
                'rang' => $entree->rank,
                'actes' => $entree->acts,
                'traceAuMonde' => $entree->world_changes,
                'destin' => $entree->fate->libelle(),
                'destinCle' => $entree->fate->value,
                'systeme' => $entree->systeme,
                'inscrite' => $entree->created_at?->isoFormat('LL'),
            ]);

        return Inertia::render('Chronique/Index', [
            'entrees' => $entrees,
            'jeu' => $jeu,
            // Les onglets de jeu, avec leurs noms d'affichage : le
            // navigateur ne connait pas les systemes.
            'jeux' => collect($jeux)->map(fn (string $cle) => [
                'cle' => $cle,
                'nom' => $this->systemes->pour($cle)->nom(),
            ])->values(),
        ]);
    }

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
