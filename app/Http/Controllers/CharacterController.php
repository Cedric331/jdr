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
            // Affiches au joueur pour qu'il sache a quoi s'attendre : les
            // roles ne changent pas la narration, ils changent la fortune
            // de depart (regles, section 6).
            'roles' => array_keys(SheetSchema::MULTIPLICATEURS_DE_ROLE),
            'enAttente' => $this->personnages->enAttenteDeFiche($partie),
        ]);
    }

    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('create', [Character::class, $partie]);

        $donnees = $request->validate([
            'description' => ['required', 'string', 'min:20', 'max:1500'],
            'role' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $this->personnages->demander(
                campagne: $partie,
                joueur: Auth::user(),
                description: $donnees['description'],
                role: $donnees['role'] ?? '',
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['description' => $e->getMessage()]);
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
            'fiche' => $personnage->estPrete() ? $personnage->sheet : null,
            'ligne' => $personnage->compact_line,
            'brief' => $personnage->creation_brief,
            'erreur' => data_get($personnage->sheet, 'erreur_creation'),
            // Montrees au joueur : les regles veulent que tout jet soit
            // affiche avec son detail, y compris celui-la.
            'tirage' => [
                'valeurs' => $personnage->valeursTirees(),
                'fortune' => (int) data_get($personnage->creation_roll, 'fortune', 0),
                'fortuneBrute' => (int) data_get($personnage->creation_roll, 'jets.fortune_brute', 0),
                'multiplicateur' => (float) data_get($personnage->creation_roll, 'jets.multiplicateur', 1),
            ],
        ];
    }
}
