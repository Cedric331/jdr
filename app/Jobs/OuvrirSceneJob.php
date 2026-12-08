<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\JournalType;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Events\MessagePosted;
use App\Mail\PartieCommence;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scene;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Gm\CostGuard;
use App\Services\Gm\ScenePromptBuilder;
use App\Services\Gm\TamponDeNarration;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\CarteDuMonde;
use App\Services\Jeu\PreferencesDeNotification;
use App\Services\Jeu\TurnService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ouvre la partie : UN SEUL appel.
 *
 * Il pose le decor et le journal de depart, puis ouvre le premier tour. Le
 * statut de la partie ne passe a « en cours » qu'une fois la scene ecrite :
 * tant que l'appel n'a pas abouti, l'hote peut relancer sans que les
 * joueurs se retrouvent devant un tour ouvert sur rien.
 */
class OuvrirSceneJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $campaignId,
    ) {}

    public function handle(
        ScenePromptBuilder $prompts,
        CostGuard $garde,
        NarrationProvider $narrateur,
        TurnOutcomeApplier $applier,
        TurnService $tours,
    ): void {
        $campagne = Campaign::with('ruleset')->find($this->campaignId);

        if ($campagne === null || $campagne->status !== CampaignStatus::Brouillon) {
            return;
        }

        // Une partie deja ouverte ne se reouvre pas : ce serait un second
        // appel pour une scene qui existe.
        if ($campagne->scenes()->exists()) {
            return;
        }

        // Reclamation ATOMIQUE : deux clics rapproches ou deux workers
        // concurrents passaient tous les deux les verifications ci-dessus et
        // payaient deux fois la scene d'ouverture. Le premier qui reclame la
        // date gagne ; la reclamation se perime, pour qu'un worker mort ne
        // bloque pas la relance.
        $pris = Campaign::query()
            ->whereKey($campagne->id)
            ->where('status', CampaignStatus::Brouillon)
            ->where(fn ($q) => $q
                ->whereNull('opening_claimed_at')
                ->orWhere('opening_claimed_at', '<', now()->subSeconds($this->timeout + 120)))
            ->update(['opening_claimed_at' => now(), 'updated_at' => now()]);

        if ($pris === 0) {
            return;
        }

        $decision = null;

        try {
            $contexte = $prompts->construire($campagne);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::OuvertureScene);

            if (! $decision->autorise) {
                $this->prevenir($campagne, (string) $decision->raison);

                return;
            }

            // Le modele decide par le garde est celui qui repond, bascule
            // vers un modele moins cher comprise.
            $contexte = $contexte->avecModele($decision->modele);

            $tampon = new TamponDeNarration($campagne->id, 0);

            $resultat = $narrateur->narrer(
                contexte: $contexte,
                surMorceau: fn (string $morceau) => $tampon->ajouter($morceau),
            );

            $tampon->terminer();

            $garde->enregistrer($decision->trace, $resultat);

            if (trim($resultat->narration) === '') {
                $this->prevenir($campagne, $resultat->modele === FakeNarrationProvider::NOM
                    // Meme piege que pour les fiches : cle presente dans le
                    // .env, mais worker demarre avant.
                    ? 'Aucune clé d\'API active dans le worker : c\'est le faux '
                        .'fournisseur qui a répondu. Lancez `make cle`, puis relancez.'
                    : 'Le MJ n\'a pas écrit de scène d\'ouverture.');

                return;
            }

            $this->ouvrir($campagne, $resultat, $applier, $tours);
        } catch (Throwable $e) {
            if ($decision !== null) {
                $garde->enregistrerErreur(
                    $decision->trace,
                    $e->getMessage(),
                    $e instanceof NarrationInterrompue ? $e : null,
                );
            }

            $this->prevenir($campagne, 'L\'ouverture a échoué. Vous pouvez relancer.');

            Log::error('Ouverture de scene en echec', [
                'partie' => $campagne->id,
                'erreur' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function ouvrir(
        Campaign $campagne,
        NarrationResult $resultat,
        TurnOutcomeApplier $applier,
        TurnService $tours,
    ): void {
        $cloture = $resultat->cloture;
        $rejets = [];

        $scene = DB::transaction(function () use ($campagne, $resultat, $cloture, $applier, &$rejets): Scene {
            $scene = $campagne->scenes()->create([
                'number' => 1,
                'title' => trim((string) ($cloture['titre_scene'] ?? '')) ?: 'Ouverture',
                'status' => SceneStatus::EnCours,
            ]);

            $applier->ecrireAuJournal(
                $campagne,
                is_array($cloture['journal'] ?? null) ? $cloture['journal'] : [],
                $rejets,
            );

            // La position INITIALE de la compagnie : le MJ ne remplit pas
            // `carte.positions` de lui-meme (mesure en production le
            // 8 decembre 2026 : zero position sur toutes les parties), et
            // la carte restait sans fanions. Le premier lieu journalise de
            // l'ouverture porte donc tout le monde, comme le lieu lui-meme
            // est deja pose au journal : il ne reste au MJ qu'a declarer
            // les deplacements.
            $premierLieu = collect(is_array($cloture['journal'] ?? null) ? $cloture['journal'] : [])
                ->first(fn ($entree): bool => is_array($entree)
                    && ($entree['type'] ?? null) === JournalType::Lieu->value
                    && trim((string) ($entree['titre'] ?? '')) !== '');

            if ($premierLieu !== null) {
                app(CarteDuMonde::class)->poserLaCompagnie(
                    $campagne,
                    (string) $premierLieu['titre'],
                );
            }

            $campagne->forceFill([
                'status' => CampaignStatus::EnCours,
                'session_started_at' => now(),
                'last_played_at' => now(),
                // L'attente est finie, et un echec precedent ne doit pas
                // rester affiche au-dessus d'une scene qui s'est ouverte.
                'opening_requested_at' => null,
                'opening_error' => null,
                'opening_claimed_at' => null,
            ])->save();

            // La table se ferme : un lien distribue pendant la mise en
            // place ne peut plus admettre personne (la policy et
            // l'acceptation le refusent toutes les deux). Le REVOQUER rend
            // cet etat lisible : sans cela, l'administration l'affichait
            // « Valide » et l'hote croyait son lien encore bon, c'est le
            // signalement 0.2. Revoque ICI et pas au lancement : si
            // l'ouverture echoue, la partie reste en brouillon et ses liens
            // doivent continuer de servir.
            $campagne->invitations()
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            MessagePosted::dispatch(Message::create([
                'campaign_id' => $campagne->id,
                'turn_id' => null,
                'author_type' => AuthorType::Mj,
                'channel' => MessageChannel::Public,
                'content' => trim($resultat->narration),
            ]));

            return $scene;
        });

        if ($rejets !== []) {
            Log::info('Entrees de journal rejetees a l ouverture', [
                'partie' => $campagne->id,
                'rejets' => $rejets,
            ]);
        }

        // Le premier tour s'ouvre sur la scene qui vient d'etre posee.
        $tours->ouvrir($campagne->fresh(), $scene);

        $this->annoncerLOuverture($campagne, $resultat->narration);
    }

    /**
     * Prevenir la table que le recit a commence.
     *
     * C'est le moment le plus attendu d'une table asynchrone, et le seul
     * que personne ne peut prevoir : chacun cree sa fiche, puis attend
     * que l'hote lance. La scene s'ecrit en une minute d'appel, souvent
     * apres que tout le monde a ferme l'onglet.
     */
    private function annoncerLOuverture(Campaign $campagne, string $narration): void
    {
        // Les premieres lignes seulement : le courriel donne envie
        // d'ouvrir la salle, il ne la remplace pas.
        $extrait = trim(Str::limit(trim($narration), 400));

        $preferences = app(PreferencesDeNotification::class);

        foreach ($campagne->members as $joueur) {
            if (! $preferences->veut($joueur, 'lancement', $campagne)) {
                continue;
            }

            Mail::to($joueur)->queue(new PartieCommence(
                titre: $campagne->title,
                prenom: $joueur->name,
                scene: $extrait,
                lienPartie: route('parties.show', $campagne->slug),
            ));
        }
    }

    private function prevenir(Campaign $campagne, string $raison): void
    {
        // Le message hors-jeu ci-dessous reste, mais il ne suffisait pas :
        // il tombe dans l'onglet ou personne ne regarde, et l'hote restait
        // devant un bouton muet. La raison est donc aussi posee sur la
        // partie, d'ou la salle la lit et l'affiche a l'endroit du clic.
        // Requete directe et non `forceFill` : l'instance en memoire date
        // d'avant la reclamation, et un champ deja nul chez elle ne serait
        // pas repute modifie, donc pas ecrit. La reclamation est rendue :
        // l'hote peut relancer tout de suite, sans attendre qu'elle perime.
        Campaign::query()->whereKey($campagne->id)->update([
            'opening_requested_at' => null,
            'opening_error' => $raison,
            'opening_claimed_at' => null,
            'updated_at' => now(),
        ]);

        $campagne->refresh();

        MessagePosted::dispatch(Message::create([
            'campaign_id' => $campagne->id,
            'turn_id' => null,
            'author_type' => AuthorType::Systeme,
            'channel' => MessageChannel::HorsJeu,
            'content' => "La partie n'a pas pu s'ouvrir. {$raison}",
        ]));
    }
}
