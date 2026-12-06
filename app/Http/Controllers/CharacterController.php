<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CharacterKind;
use App\Models\Campaign;
use App\Models\Character;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\CharacterService;
use App\Services\Jeu\FichePourImpression;
use App\Systemes\Registre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Creation du personnage d'un joueur.
 *
 * Le joueur decrit ce qu'il veut en quelques lignes ; le MJ en fait une
 * fiche complete. Aucun appel a l'API ne part d'ici : tout passe par
 * CreerFicheJob.
 */
class CharacterController extends Controller
{
    public function __construct(
        private readonly CharacterService $personnages,
        private readonly Registre $systemes,
    ) {}

    public function show(Campaign $partie): Response
    {
        $this->authorize('view', $partie);

        $personnage = $this->sien($partie);

        $systeme = $this->systemes->pourLaPartie($partie);

        return Inertia::render('Parties/Personnage', [
            'partie' => [
                'slug' => $partie->slug,
                'titre' => $partie->title,
                'univers' => $partie->world_prompt,
                'estHote' => Auth::user()->estHoteDe($partie),
                // Le jeu decide des questions posees et de la fiche rendue :
                // le navigateur resout le bon ecran avec cette cle.
                'systeme' => $systeme->cle(),
            ],
            'personnage' => $personnage === null ? null : $this->presenter($personnage),
            'retouchesRestantes' => $personnage === null
                ? CharacterService::RETOUCHES_MAX
                : max(0, CharacterService::RETOUCHES_MAX - $personnage->creation_attempts),
            // Les questions posees au joueur, et les choix proposes. Elles
            // viennent du JEU : la Terre du Milieu demande un peuple et une
            // epoque, D&D demandera une race et une classe.
            'choix' => $systeme->questionsDeCreation(),
            'enAttente' => $this->personnages->enAttenteDeFiche($partie),
        ]);
    }

    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('create', [Character::class, $partie]);

        $systeme = $this->systemes->pourLaPartie($partie);

        $donnees = $request->validate($systeme->reglesDeCreation());

        // Un refus de regle se dit AVANT l'appel : un age hors des bornes
        // de son peuple ferait payer une fiche qui sera rejetee.
        //
        // La PHRASE vient du jeu, pas d'ici : « le MJ l'explique en une
        // phrase et demande un autre age » (section 2), et un refus muet
        // laisserait le joueur devant un formulaire qui ne veut pas de lui
        // sans lui dire pourquoi.
        // Le CHAMP vient du jeu : attache en dur a « age », le message
        // n'apparaissait nulle part sur un formulaire de D&D, qui n'a pas
        // ce champ. Le joueur voyait son envoi refuse sans explication.
        $refus = $systeme->refusDeCreation($donnees);

        if ($refus !== null) {
            return back()
                ->withErrors([$refus['champ'] => $refus['message']])
                ->withInput();
        }

        try {
            $this->personnages->demander(
                campagne: $partie,
                joueur: Auth::user(),
                reponses: $donnees,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['peuple' => $e->getMessage()]);
        }

        // Deux chemins selon le jeu : repartition libre, rien n'est encore
        // parti au MJ ; sinon la generation est deja en file.
        return back()->with('succes', $systeme->bornesDeRepartition() !== null
            ? 'Les dés sont lancés, ils ne changeront plus : placez vos points, ou confiez-les au maître du jeu.'
            : 'Le MJ prépare votre personnage. Les dés sont déjà lancés : ils ne changeront plus.');
    }

    /**
     * Le joueur place ses points, ou les delegue au MJ.
     *
     * C'est la deuxieme marche de la creation pour les jeux a repartition
     * libre : les des sont tires, rien n'est encore parti au MJ. La somme
     * placee doit faire EXACTEMENT le capital des des : en dessous, des
     * points se perdraient en silence ; au-dessus, ce serait une relance.
     */
    public function repartir(Request $request, Campaign $partie): RedirectResponse
    {
        $personnage = $this->sien($partie);

        if ($personnage === null) {
            return back()->withErrors(['caracteristiques' => 'Aucun personnage en création.']);
        }

        $this->authorize('update', $personnage);

        $bornes = $this->systemes->pourLaPartie($partie)->bornesDeRepartition();

        if ($bornes === null) {
            return back()->withErrors(['caracteristiques' => 'Ce jeu ne répartit pas librement.']);
        }

        $donnees = $request->validate([
            'deleguer' => ['sometimes', 'boolean'],
            'caracteristiques' => ['required_without:deleguer', 'array'],
            'caracteristiques.*' => ['integer', "min:{$bornes['min']}", "max:{$bornes['max']}"],
        ]);

        $placees = null;

        if (! ($donnees['deleguer'] ?? false)) {
            // Les caracteristiques attendues viennent du JEU : ce
            // controleur ne connait ni la Force ni la Dexterite.
            $brutes = (array) ($donnees['caracteristiques'] ?? []);
            $placees = [];

            foreach ($bornes['caracteristiques'] as $carac) {
                if (! isset($brutes[$carac])) {
                    return back()->withErrors([
                        'caracteristiques' => 'Toutes les caractéristiques doivent être placées.',
                    ]);
                }

                $placees[$carac] = (int) $brutes[$carac];
            }

            $capital = array_sum(array_map(
                'intval',
                (array) data_get($personnage->creation_roll, 'valeurs', []),
            ));

            if (array_sum($placees) !== $capital) {
                return back()->withErrors([
                    'caracteristiques' => 'La somme placée doit faire exactement '
                        .$capital.' points : vous en avez placé '.array_sum($placees).'.',
                ]);
            }
        }

        try {
            $this->personnages->repartir($personnage, $placees);
        } catch (RuntimeException $e) {
            return back()->withErrors(['caracteristiques' => $e->getMessage()]);
        }

        return back()->with('succes', $placees === null
            ? 'Le maître du jeu placera vos points. Il prépare votre fiche.'
            : 'Vos points sont placés. Le maître du jeu prépare votre fiche.');
    }

    /**
     * Une autre version, sur les memes des.
     */
    public function retoucher(Request $request, Campaign $partie): RedirectResponse
    {
        $personnage = $this->sien($partie);

        if ($personnage === null) {
            return back()->withErrors(['description' => 'Aucun personnage à retoucher.']);
        }

        $this->authorize('update', $personnage);

        $donnees = $request->validate([
            'precisions' => ['nullable', 'string', 'max:600'],
        ]);

        try {
            $this->personnages->retoucher($personnage, $donnees['precisions'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['precisions' => $e->getMessage()]);
        }

        return back()->with('succes', 'Nouvelle version demandée. Les caractéristiques tirées restent les mêmes.');
    }

    /**
     * Le joueur accepte sa fiche et rejoint la table.
     *
     * Pas d'etape supplementaire en base : la fiche etait deja prete. Ce
     * geste existe pour que le joueur sorte de la creation par une porte
     * claire, plutot qu'en cherchant un lien de retour.
     */
    public function valider(Campaign $partie): RedirectResponse
    {
        $personnage = $this->sien($partie);

        if ($personnage === null || ! $personnage->estPrete()) {
            return back()->with('erreur', 'Votre fiche n\'est pas encore prête.');
        }

        // Arrive en cours de partie : c'est ici qu'il devient un joueur
        // attendu, et que le MJ recoit la consigne de l'introduire dans la
        // fiction. Sans effet pour un joueur de la mise en place.
        app(CampaignService::class)->accueillirEnCours($partie, Auth::user(), $personnage);

        return redirect()
            ->route('parties.show', $partie)
            ->with('succes', "{$personnage->name} rejoint la table.");
    }

    /**
     * La fiche, mise en page pour le PAPIER.
     *
     * Les joueurs de table aiment poser la feuille a cote du clavier. Une
     * vraie page d'impression, pas la salle passee a l'imprimante : encre
     * noire, filets, et des lignes au crayon. Chacun n'imprime que la
     * sienne : la fiche des autres ne se lit pas plus sur papier qu'a
     * l'ecran.
     */
    public function imprimer(Campaign $partie): View
    {
        $this->authorize('view', $partie);

        $personnage = $this->sien($partie);

        abort_if($personnage === null || ! $personnage->estPrete(), 404);

        return view('imprimables.fiche', [
            'partie' => $partie,
            'personnage' => $personnage,
            'systeme' => $this->systemes->pourLaPartie($partie)->nom(),
            'presentation' => app(FichePourImpression::class)
                ->depuis($personnage->ficheAffichee()),
        ]);
    }

    private function sien(Campaign $partie): ?Character
    {
        return $partie->characters()
            ->where('user_id', Auth::id())
            ->where('kind', CharacterKind::Pj)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function presenter(Character $personnage): array
    {
        $tirage = $this->systemes
            ->pourLaPartie($personnage->campaign)
            ->tirageAffiche(
                (array) $personnage->creation_roll,
                (array) $personnage->creation_answers,
            );

        return [
            'id' => $personnage->id,
            'nom' => $personnage->name,
            'etat' => $personnage->sheet_status->value,
            'etatLibelle' => $personnage->sheet_status->libelle(),
            'fiche' => $personnage->estPrete() ? $personnage->ficheAffichee() : null,
            'ligne' => $personnage->compact_line,
            'brief' => $personnage->creation_brief,
            // Pour reafficher le formulaire rempli : le joueur ne doit pas
            // tout ressaisir pour demander une autre version.
            'reponses' => $personnage->creation_answers ?? [],
            'erreur' => data_get($personnage->sheet, 'erreur_creation'),
            // Le va-et-vient avec le MJ : ses explications, et les
            // corrections demandees par le joueur.
            'echanges' => $personnage->echangesDeCreation(),
            // Montre au joueur : les regles veulent que tout jet soit
            // affiche avec son detail, y compris celui-la. Ce qu'il y a a
            // montrer depend du jeu.
            'tirage' => $tirage,
            // Hors du tirage, parce que ce n'est pas un jet : c'est ce que
            // le peuple retenu ajoute aux valeurs sorties, et le joueur doit
            // retrouver d'ou viennent les points de sa fiche.
            'bonusPeuple' => $tirage['bonusPeuple'] ?? null,
        ];
    }
}
