<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Ruleset;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\TurnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $parties,
        private readonly TurnService $tours,
    ) {}

    public function index(): Response
    {
        $utilisateur = Auth::user();

        return Inertia::render('Parties/Index', [
            'parties' => $utilisateur->campaigns()
                ->with('ruleset:id,label,version')
                ->withCount('members')
                ->orderByDesc('last_played_at')
                ->orderByDesc('campaigns.created_at')
                ->get()
                ->map(fn (Campaign $partie) => [
                    'id' => $partie->id,
                    'slug' => $partie->slug,
                    'titre' => $partie->title,
                    'statut' => $partie->status->libelle(),
                    'regles' => $partie->ruleset->nomComplet(),
                    'joueurs' => $partie->members_count,
                    'role' => $partie->pivot->role,
                ]),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Campaign::class);

        return Inertia::render('Parties/Creer', [
            'systemes' => Ruleset::query()
                ->publiee()
                ->orderBy('slug')
                ->orderByDesc('version')
                ->get()
                ->groupBy('slug')
                // Une seule entree par systeme : sa derniere version publiee.
                ->map(fn ($versions) => $versions->first())
                ->values()
                ->map(fn (Ruleset $r) => [
                    'id' => $r->id,
                    'nom' => $r->nomComplet(),
                ]),
            'defauts' => Campaign::REGLAGES_PAR_DEFAUT,
            // Le choix du modele vient du registre, pas d'une liste en dur :
            // activer ou retirer un modele est un geste d'administration.
            'modeles' => AiModel::disponiblesPour(AiUsage::Narration)
                ->map(fn (AiModel $m) => [
                    'id' => $m->model_id,
                    'nom' => $m->label,
                    'defaut' => in_array(
                        AiUsage::Narration->value,
                        $m->defaut_pour ?? [],
                        true,
                    ),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Campaign::class);

        $donnees = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'ruleset_id' => ['nullable', 'integer', 'exists:rulesets,id'],
            'world_prompt' => ['nullable', 'string', 'max:4000'],
            'settings.longueur_narration' => ['nullable', 'in:court,moyen,long'],
            'settings.minuteur_secondes' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'settings.max_tokens' => ['nullable', 'integer', 'min:200', 'max:4000'],
            'settings.budget_seance_usd' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.modele_narration' => ['nullable', 'string', 'exists:ai_models,model_id'],
        ]);

        $partie = $this->parties->creer(Auth::user(), $donnees);

        return redirect()
            ->route('parties.show', $partie)
            ->with('succes', 'Partie creee. Invitez vos joueurs avec le lien de la salle.');
    }

    /**
     * La salle de jeu.
     */
    public function show(Campaign $partie): Response
    {
        $this->authorize('view', $partie);

        $utilisateur = Auth::user();
        $tour = $partie->tourCourant();

        return Inertia::render('Parties/Salle', [
            'partie' => [
                'id' => $partie->id,
                'slug' => $partie->slug,
                'titre' => $partie->title,
                'statut' => $partie->status->value,
                'regles' => $partie->ruleset->nomComplet(),
                'estHote' => $utilisateur->estHoteDe($partie),
                'minuteur' => (int) $partie->reglage('minuteur_secondes'),
            ],
            'tour' => $tour === null ? null : [
                'id' => $tour->id,
                'numero' => $tour->number,
                'statut' => $tour->status->value,
                'attendus' => $this->tours->attendus($tour),
                'monStatut' => $tour->participants()
                    ->whereKey($utilisateur->id)
                    ->first()?->pivot?->status ?? 'en_attente',
                'premiereValidationA' => $tour->first_ready_at?->toIso8601String(),
            ],
            'joueurs' => $partie->members()
                ->get(['users.id', 'users.name'])
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'nom' => $u->name,
                    'role' => $u->pivot->role,
                    'actif' => (bool) $u->pivot->active,
                ]),
            'messages' => $partie->messages()
                ->visiblePar($utilisateur)
                ->with(['user:id,name', 'character:id,name'])
                ->orderBy('id')
                ->limit(200)
                ->get()
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'canal' => $m->channel->value,
                    'auteur' => $m->user?->name ?? $m->author_type->libelle(),
                    'auteurType' => $m->author_type->value,
                    'personnage' => $m->character?->name,
                    'contenu' => $m->content,
                    'horsFiction' => $m->estHorsFiction(),
                    'date' => $m->created_at->toIso8601String(),
                ]),
            'maFiche' => $partie->characters()
                ->where('user_id', $utilisateur->id)
                ->first()?->only(['id', 'name', 'sheet', 'compact_line']),
        ]);
    }
}
