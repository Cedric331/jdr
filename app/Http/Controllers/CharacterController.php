<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CharacterKind;
use App\Models\Campaign;
use App\Models\Character;
use App\Services\Jeu\CharacterService;
use App\Services\Rules\SheetSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        private readonly SheetSchema $schema,
    ) {}

    public function show(Campaign $partie): Response
    {
        $this->authorize('view', $partie);

        $personnage = $this->sien($partie);

        return Inertia::render('Parties/Personnage', [
            'partie' => [
                'slug' => $partie->slug,
                'titre' => $partie->title,
                'univers' => $partie->world_prompt,
                'estHote' => Auth::user()->estHoteDe($partie),
            ],
            'personnage' => $personnage === null ? null : $this->presenter($personnage),
            'retouchesRestantes' => $personnage === null
                ? CharacterService::RETOUCHES_MAX
                : max(0, CharacterService::RETOUCHES_MAX - $personnage->creation_attempts),
            // Les sept questions des regles (section 2.1), avec leurs choix
            // proposes. Le joueur peut toujours repondre autre chose : les
            // regles disent « choix proposes, reponse libre possible ».
            'choix' => [
                'peuples' => collect(SheetSchema::PEUPLES)
                    ->map(fn (string $p) => [
                        'nom' => $p,
                        'bonus' => $this->schema->bonusLisible($p),
                    ])
                    ->all(),
                'lieux' => SheetSchema::LIEUX,
                'epoques' => SheetSchema::EPOQUES,
                'ambiances' => SheetSchema::AMBIANCES,
                // Groupes par multiplicateur : le role decide de la fortune
                // de depart, le joueur doit le voir en choisissant.
                'roles' => $this->schema->rolesParFortune(),
                // Les talents sont une liste d'EXEMPLES par domaine
                // (section 18) : le joueur en choisit deux, coherents avec
                // son peuple, son origine et son role. Les afficher en
                // clair lui evite de deviner ce que le document autorise.
                'talents' => SheetSchema::TALENTS_PAR_DOMAINE,
                // Les bornes d'age de chaque peuple (section 2). Sans
                // elles, le joueur propose un age au hasard et se le fait
                // refuser, ce qui est exactement ce qu'il faut eviter.
                'ages' => collect(SheetSchema::AGES_PAR_PEUPLE)
                    ->map(fn (array $t, string $cle) => [
                        'peuple' => $cle,
                        'majorite' => $t['majorite'],
                        'max' => $t['max'],
                        'venerable' => $t['venerable'],
                    ])
                    ->values()
                    ->all(),
            ],
            'enAttente' => $this->personnages->enAttenteDeFiche($partie),
        ]);
    }

    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('create', [Character::class, $partie]);

        $donnees = $request->validate([
            // Le peuple et le role sont les deux seules reponses qui ont un
            // effet CHIFFRE : bonus de caracteristiques et fortune de
            // depart. Le reste nourrit le recit.
            'peuple' => ['required', 'string', 'max:60'],
            'role' => ['required', 'string', 'max:60'],
            'origine' => ['nullable', 'string', 'max:120'],
            'epoque' => ['nullable', 'string', 'max:120'],
            'lieu_depart' => ['nullable', 'string', 'max:120'],
            'motivation' => ['nullable', 'string', 'max:120'],
            'ambiance' => ['nullable', 'string', 'max:120'],
            'nom' => ['nullable', 'string', 'max:60'],
            // L'age modifie les caracteristiques et la facon dont les
            // autres traitent le personnage (section 2) : c'est le
            // troisieme choix a effet chiffre, apres le peuple et le role.
            'age' => ['required', 'integer', 'min:1', 'max:10000'],
            // Deux talents a la creation (section 18), +3 aux jets ou ils
            // s'appliquent.
            'talents' => ['required', 'array', 'size:'.SheetSchema::TALENTS_A_LA_CREATION],
            'talents.*' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1500'],
        ]);

        // « Un age au-dela du maximum de son peuple, ou en dessous de la
        // majorite, est refuse : le MJ l'explique en une phrase et demande
        // un autre age. » Le refuser ici evite de depenser un appel pour
        // une fiche qui sera rejetee.
        $refus = $this->schema->refusDAge($donnees['peuple'], (int) $donnees['age']);

        if ($refus !== null) {
            return back()->withErrors(['age' => $refus])->withInput();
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

        return back()->with(
            'succes',
            'Le MJ prépare votre personnage. Les dés sont déjà lancés : ils ne changeront plus.',
        );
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

        return redirect()
            ->route('parties.show', $partie)
            ->with('succes', "{$personnage->name} rejoint la table.");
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
            // Montrees au joueur : les regles veulent que tout jet soit
            // affiche avec son detail, y compris celui-la.
            'tirage' => [
                'valeurs' => $personnage->valeursTirees(),
                'fortune' => (int) data_get($personnage->creation_roll, 'fortune', 0),
                'fortuneBrute' => (int) data_get($personnage->creation_roll, 'jets.fortune_brute', 0),
                'multiplicateur' => (float) data_get($personnage->creation_roll, 'jets.multiplicateur', 1),
            ],
            // Le bonus du peuple retenu, pour que le joueur retrouve d'ou
            // viennent les points ajoutes a ses valeurs tirees.
            'bonusPeuple' => $this->schema->bonusLisible(
                (string) data_get($personnage->creation_answers, 'peuple', ''),
            ),
        ];
    }
}
