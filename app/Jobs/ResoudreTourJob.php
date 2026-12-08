<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Enums\TurnStatus;
use App\Events\MessagePosted;
use App\Events\TurnStatusChanged;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Turn;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\GardeDesAcquisitions;
use App\Services\Gm\GardeDesJets;
use App\Services\Gm\GardeDuSecret;
use App\Services\Gm\GuardDecision;
use App\Services\Gm\MemoryCompactor;
use App\Services\Gm\TamponDeNarration;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\TurnService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resout un tour : UN SEUL appel a l'API, en arriere-plan.
 *
 * Jamais dans le cycle d'une requete HTTP. Le verrou pris en entree
 * garantit qu'un tour n'est resolu qu'une fois, donc qu'on ne paie jamais
 * deux fois le meme appel.
 */
class ResoudreTourJob implements ShouldQueue
{
    use Queueable;

    /**
     * Pas de nouvelle tentative automatique : un echec a mi-chemin a pu
     * appliquer une partie de la cloture. On prefere rendre la main a
     * l'hote plutot que de rejouer un appel facture.
     */
    public int $tries = 1;

    /**
     * Partage avec la commande des tours expires : c'est a partir de ce
     * delai, plus une marge, qu'un verrou de resolution est juge perime.
     */
    public const int TIMEOUT = 300;

    public int $timeout = self::TIMEOUT;

    public function __construct(
        public int $turnId,
    ) {}

    public function handle(
        TurnService $tours,
        ContextBuilder $contextes,
        CostGuard $garde,
        ToolRegistry $outils,
        TurnOutcomeApplier $applier,
        NarrationProvider $narrateur,
        MemoryCompactor $compacteur,
    ): void {
        $tour = Turn::with('campaign')->find($this->turnId);

        if ($tour === null || $tour->status !== TurnStatus::Ouvert) {
            return;
        }

        if ($tours->verrouiller($tour) === null) {
            // Un autre processus a deja pris ce tour.
            return;
        }

        $tour->refresh();
        $campagne = $tour->campaign;
        $decision = null;

        try {
            // Tout marqueur d'arrivee pose AVANT cet instant entrera dans le
            // prompt ; un marqueur pose pendant que le MJ ecrit attendra le
            // tour suivant, et ne doit pas etre solde par celui-ci.
            $arriveesVuesAvant = now();

            $contexte = $contextes->construire($tour);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::Narration, $tour);

            if (! $decision->autorise) {
                $this->refuser($tour, $tours, (string) $decision->raison);

                return;
            }

            // Le modele decide par le garde est celui qui repond : s'il a
            // retrograde vers un modele moins cher, l'appel part la-bas,
            // sinon `ai_calls` facturerait le mauvais tarif. Et les OUTILS
            // suivent : le schema de cloture n'est pas le meme pour un
            // modele a cloture allegee, servir celui du modele d'origine
            // donnerait a Haiku les sections qu'on lui retire expres.
            $contexte = $contexte->avecModele(
                $decision->modele,
                $outils->definitions($campagne, $decision->modele),
            );

            $tampon = new TamponDeNarration($campagne->id, $tour->id);

            $resultat = $narrateur->narrer(
                contexte: $contexte,
                surMorceau: fn (string $morceau) => $tampon->ajouter($morceau),
                executerOutil: fn (string $nom, array $entree) => $outils->executer(
                    $nom, $entree, $campagne, $tour,
                ),
                // Une acquisition sans source revient au MJ pour qu'il
                // corrige dans la meme boucle ; l'application finale
                // filtrera ce qui resterait. Resolu ici plutot qu'injecte
                // dans handle, pour la meme raison que GardeDuSecret.
                // Deux gardes au meme crochet : l'acquisition sans source,
                // et la tentative tranchee sans de. La seconde ne regarde
                // que les modeles prescriptifs, Opus lancant deja les
                // siens et payant ses allers-retours bien plus cher.
                validerCloture: fn (array $cloture): array => [
                    ...app(GardeDesAcquisitions::class)->refus($tour, $cloture),
                    ...app(GardeDesJets::class)->refus($tour, $cloture, $contexte->modele),
                ],
            );

            $tampon->terminer();

            $garde->enregistrer($decision->trace, $resultat);

            // La narration vient de la cloture. Le texte libre reste
            // accepte en complement : certains modeles ecrivent avant
            // d'appeler l'outil, et il serait dommage de le jeter.
            $narration = trim(
                (string) ($resultat->cloture['narration'] ?? '')
            ) ?: $resultat->narration;

            // LE DERNIER VERROU SUR LE SECRET, et le seul qui agisse.
            //
            // Trois verrous de code protegent deja une reponse privee ; le
            // quatrieme etait une consigne au MJ, et c'est le seul qui ait
            // deja cede. Une narration publique part a toute la table en
            // direct et ne se rattrape pas : mieux vaut une phrase coupee
            // qu'un secret livre.
            //
            // Possible ICI, et seulement ici, parce que la reponse n'est
            // pas diffusee au fil de l'ecriture : elle arrive entiere, et
            // on voit donc la narration ET les reponses privees avant que
            // rien ne parte.
            // Resolu ici plutot qu'injecte dans `handle` : la signature de
            // ce job est appelee a la main par une dizaine de tests, et un
            // parametre de plus les casserait tous pour un service qui ne
            // sert qu'a une ligne. `failed()` fait deja de meme.
            [$narration] = app(GardeDuSecret::class)->filtrer(
                $narration,
                array_map(
                    fn (array $m): string => (string) ($m['contenu'] ?? ''),
                    array_filter(
                        (array) ($resultat->cloture['messages_prives'] ?? []),
                        'is_array',
                    ),
                ),
            );

            $this->enregistrerLaNarration($tour, $narration);

            if ($resultat->estTronquee()) {
                // La reponse a ete coupee par max_tokens : `cloturer_tour`
                // peut manquer. Mieux vaut ne rien appliquer que d'appliquer
                // une cloture a moitie.
                Log::warning('Narration tronquee par max_tokens', ['tour' => $tour->id]);
                $rapport = null;
            } else {
                $rapport = $resultat->cloture !== []
                    ? $applier->appliquer($tour, $resultat->cloture)
                    : null;
            }

            $tour->forceFill([
                'status' => TurnStatus::Resolu,
                'resolved_at' => now(),
                'lock_token' => null,
                'locked_at' => null,
                'budget_refused_at' => null,
            ])->save();

            // L'arrivee du nouveau venu vient d'etre jouee : le marqueur ne
            // doit pas se repeter a chaque tour.
            $campagne->characters()
                ->whereNotNull('a_introduire_depuis')
                ->where('a_introduire_depuis', '<=', $arriveesVuesAvant)
                ->update(['a_introduire_depuis' => null]);
        } catch (Throwable $e) {
            $this->echouer($tour, $tours, $garde, $decision, $e);

            throw $e;
        }

        // A partir d'ici le tour est paye, applique et marque resolu : plus
        // RIEN ne doit le rebasculer en echec. Un rate sur l'ouverture du
        // tour suivant ou le compactage se journalise et se repare a la
        // main ; il ne fait pas rejouer un appel facture dont la cloture
        // serait appliquee deux fois.
        $campagne->forceFill(['last_played_at' => now()])->save();

        TurnStatusChanged::dispatch($tour);

        try {
            // L'histoire peut s'etre arretee d'elle-meme, par exemple quand
            // plus aucun personnage n'est vivant. Ouvrir le tour suivant
            // laisserait la table devant un composeur sur une histoire finie.
            if (filled($rapport['conclusion'] ?? null)) {
                ConclurePartieJob::dispatch($campagne->id, (string) $rapport['conclusion']);

                return;
            }

            $campagne = $campagne->fresh();

            // La partie a pu etre close pendant la resolution : on n'ouvre
            // pas de tour sur une histoire terminee.
            if ($campagne->status !== CampaignStatus::Terminee) {
                // Le tour suivant s'ouvre aussitot : les joueurs enchainent.
                $tours->ouvrir($campagne);
            }

            // Le compactage part en arriere-plan : il ne doit jamais
            // retarder un tour.
            $this->compacterSiNecessaire($campagne, $rapport, $compacteur);
        } catch (Throwable $e) {
            Log::error('Suite de tour en echec apres resolution', [
                'tour' => $tour->id,
                'erreur' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Le worker est mort sans passer par le `catch` : timeout du job,
     * memoire, redeploiement. Sans ce filet, le tour resterait verrouille et
     * la table figee sur « le MJ ecrit... » pour toujours. La liberation est
     * conditionnelle : un tour deja resolu n'est jamais touche.
     */
    public function failed(?Throwable $e): void
    {
        // Une tentative qui n'a JAMAIS tourne n'a rien a rendre.
        //
        // La file reprenait le job avant la fin du precedent, et la reprise
        // echouait sur-le-champ : elle rendait alors le verrou d'une
        // resolution encore en vol, et annoncait a la table que le MJ
        // n'avait pas pu repondre, quinze secondes avant que la narration
        // n'arrive. La cause est reglee dans `config/queue.php`, mais ce
        // filet reste : un verrou ne doit pouvoir etre rendu QUE par la
        // tentative qui l'a pris, ou par le tour de garde du planificateur,
        // qui lui sait distinguer un worker tue d'un worker lent.
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Tentative de resolution reprise avant la fin de la precedente', [
                'tour' => $this->turnId,
            ]);

            return;
        }

        $tour = Turn::find($this->turnId);

        if ($tour === null || $tour->status !== TurnStatus::EnResolution) {
            return;
        }

        app(TurnService::class)->liberer($tour, echoue: true);

        $this->messageSysteme(
            $tour,
            'Le MJ n\'a pas pu répondre. L\'hôte peut relancer la résolution.',
        );

        Log::error('Resolution de tour interrompue, verrou rendu', [
            'tour' => $tour->id,
            'erreur' => $e?->getMessage(),
        ]);
    }

    /**
     * @param  array{scene_terminee: int|null, conclusion: string|null}|null  $rapport
     */
    private function compacterSiNecessaire(
        Campaign $campagne,
        ?array $rapport,
        MemoryCompactor $compacteur,
    ): void {
        $sceneTerminee = $rapport['scene_terminee'] ?? null;

        if ($sceneTerminee !== null) {
            CompacterMemoireJob::dispatch($campagne->id, $sceneTerminee);

            return;
        }

        if ($compacteur->doitCompacter($campagne)) {
            CompacterMemoireJob::dispatch($campagne->id);
        }
    }

    private function refuser(Turn $tour, TurnService $tours, string $raison): void
    {
        // Le tour reste OUVERT : les joueurs n'ont pas a rejouer leurs
        // actions. Mais la relance automatique s'arrete ici : sans ce
        // marqueur, le planificateur redispatcherait chaque minute, un
        // message systeme et une ligne ai_calls refusee a chaque fois.
        $tour->forceFill(['budget_refused_at' => now()])->save();

        $tours->liberer($tour, echoue: false);

        $this->messageSysteme(
            $tour,
            "Le tour n'a pas été résolu. {$raison} L'hôte peut ajuster le "
            .'budget dans les réglages de la partie puis forcer la '
            .'résolution, ou reprendre la séance plus tard.',
        );
    }

    private function echouer(
        Turn $tour,
        TurnService $tours,
        CostGuard $garde,
        ?GuardDecision $decision,
        Throwable $e,
    ): void {
        if ($decision !== null) {
            // Les allers-retours deja servis ont ete factures : l'appel est
            // solde a son cout reel, pas a zero.
            $garde->enregistrerErreur(
                $decision->trace,
                $e->getMessage(),
                $e instanceof NarrationInterrompue ? $e : null,
            );
        }

        $tours->liberer($tour, echoue: true);

        $this->messageSysteme(
            $tour,
            "Le MJ n'a pas pu répondre. L'hôte peut relancer la résolution.",
        );

        Log::error('Resolution de tour en echec', [
            'tour' => $tour->id,
            'erreur' => $e->getMessage(),
        ]);
    }

    private function enregistrerLaNarration(Turn $tour, string $narration): void
    {
        if (trim($narration) === '') {
            return;
        }

        MessagePosted::dispatch(Message::create([
            'campaign_id' => $tour->campaign_id,
            'turn_id' => $tour->id,
            'author_type' => AuthorType::Mj,
            'channel' => MessageChannel::Public,
            'content' => trim($narration),
        ]));
    }

    private function messageSysteme(Turn $tour, string $contenu): void
    {
        MessagePosted::dispatch(Message::create([
            'campaign_id' => $tour->campaign_id,
            'turn_id' => $tour->id,
            'author_type' => AuthorType::Systeme,
            'channel' => MessageChannel::Public,
            'content' => $contenu,
        ]));
    }
}
